<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One row of an uploaded file, as it is in the file. App\Imports\Preview works out what will be done with it.
 */
#[Fillable(['number', 'data', 'category', 'item_key', 'is_skipped'])]
class ImportRow extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'number' => 'integer',
            'data' => 'array',
            'is_skipped' => 'boolean',
        ];
    }

    /** @return BelongsTo<Import, $this> */
    public function import(): BelongsTo
    {
        return $this->belongsTo(Import::class);
    }

    /** What the file has in a column. Null when that is empty, or isn't in the file. */
    public function value(string $column): int|float|string|null
    {
        return $this->data[$column] ?? null;
    }
}
