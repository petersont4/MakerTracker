<?php

namespace App\Models;

use App\Enums\ImportType;
use App\Imports\ExcelFile;
use App\Imports\InventoryPreview;
use App\Imports\Preview;
use App\Imports\ReceiptsPreview;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;

/**
 * An Excel file that was uploaded. Until it is imported it is a preview, and changes nothing else. After that
 * its rows are deleted, and it is only kept to notice when the same file is uploaded again.
 */
#[Fillable(['type', 'file_name', 'fingerprint', 'skipped_columns', 'location_types'])]
class Import extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'type' => ImportType::class,
            'skipped_columns' => 'array',
            'location_types' => 'array',
            'imported_at' => 'datetime',
        ];
    }

    /** @return HasMany<ImportRow, $this> */
    public function rows(): HasMany
    {
        return $this->hasMany(ImportRow::class)->orderBy('number');
    }

    /** @return HasMany<ImportImage, $this> */
    public function images(): HasMany
    {
        return $this->hasMany(ImportImage::class);
    }

    /** The preview that someone has open, if any. Everybody has one at a time. */
    public static function openFor(User $user): ?self
    {
        return self::query()->where('user_id', $user->id)->whereNull('imported_at')->latest('id')->first();
    }

    /** Opens the preview of a file, in place of the one that was open. */
    public static function start(ExcelFile $file, string $fileName, User $user): self
    {
        return DB::transaction(function () use ($file, $fileName, $user) {
            self::query()->where('user_id', $user->id)->whereNull('imported_at')->delete();

            $import = new self([
                'type' => $file->type,
                'file_name' => $fileName,
                'fingerprint' => $file->fingerprint(),
                'skipped_columns' => $file->skippedColumns,
            ]);
            $import->user_id = $user->id;
            $import->save();

            foreach (array_chunk($file->rows, 500, preserve_keys: true) as $rows) {
                ImportRow::query()->insert(array_map(fn (int $number, array $data) => [
                    'import_id' => $import->id,
                    'number' => $number,
                    'data' => json_encode($data),
                    'category' => isset($data['category']) ? mb_substr((string) $data['category'], 0, 255) : null,
                    'created_at' => now(),
                    'updated_at' => now(),
                ], array_keys($rows), $rows));
            }

            return $import;
        });
    }

    public function preview(): Preview
    {
        return match ($this->type) {
            ImportType::Inventory => new InventoryPreview($this),
            ImportType::Receipts => new ReceiptsPreview($this),
        };
    }

    /** The last time that a file with the same rows was imported. */
    public function earlierImport(): ?self
    {
        return self::query()->where('fingerprint', $this->fingerprint)->whereNotNull('imported_at')->latest('imported_at')->first();
    }

    /**
     * Saves everything in the preview that isn't skipped. All of it is saved, or nothing when something goes wrong.
     *
     * @return int How many rows were imported. 0 when it was imported already.
     */
    public function run(): int
    {
        return DB::transaction(function () {
            // A second click waits here, and then sees that it was done.
            $import = self::query()->whereKey($this->id)->lockForUpdate()->first();

            if ($import === null || $import->imported_at !== null) {
                return 0;
            }

            $preview = $import->preview();
            $count = $preview->importedLines()->count();

            if ($count === 0) {
                return 0;
            }

            $preview->save();
            $import->imported_at = now();
            $import->save();
            $import->rows()->delete();

            return $count;
        });
    }
}
