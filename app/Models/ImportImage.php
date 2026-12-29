<?php

namespace App\Models;

use App\Exceptions\CannotDownloadImage;
use App\Support\ItemImage;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Storage;

/**
 * An image that an imported file has a URL for. These are downloaded after the import, by the ImportImages page.
 * They are deleted once that is done.
 */
#[Fillable(['tool_id', 'supply_id', 'url', 'error', 'downloaded_at'])]
class ImportImage extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['downloaded_at' => 'datetime'];
    }

    /** @return BelongsTo<Import, $this> */
    public function import(): BelongsTo
    {
        return $this->belongsTo(Import::class);
    }

    /** @return BelongsTo<Tool, $this> */
    public function tool(): BelongsTo
    {
        return $this->belongsTo(Tool::class);
    }

    /** @return BelongsTo<Supply, $this> */
    public function supply(): BelongsTo
    {
        return $this->belongsTo(Supply::class);
    }

    public function item(): Tool|Supply
    {
        return $this->tool ?? $this->supply;
    }

    /** @param  Builder<self>  $query */
    #[Scope]
    protected function importedBy(Builder $query, User $user): void
    {
        $query->whereRelation('import', 'user_id', $user->id);
    }

    /** @param  Builder<self>  $query */
    #[Scope]
    protected function waiting(Builder $query): void
    {
        $query->whereNull('downloaded_at')->whereNull('error');
    }

    /** Downloads it for its item, unless that has an image by now. */
    public function download(): void
    {
        // Only one page can take it. When the download is cut off, this is what is left.
        if (self::query()->whereKey($this->id)->waiting()->update(['error' => 'The download was interrupted.']) === 0) {
            return;
        }

        if ($this->item()->image !== null) {
            $this->delete();

            return;
        }

        try {
            $image = ItemImage::download($this->url);
        } catch (CannotDownloadImage $exception) {
            $this->update(['error' => $exception->getMessage()]);

            return;
        }

        // The item can have changed while it was downloading.
        $item = $this->item()->fresh();

        if ($item === null || $item->image !== null) {
            Storage::disk(ItemImage::DISK)->delete($image);
            $this->delete();

            return;
        }

        $item->update(['image' => $image]);
        self::query()->whereKey($this->id)->update(['error' => null, 'downloaded_at' => now()]);
    }
}
