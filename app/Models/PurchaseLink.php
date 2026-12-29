<?php

namespace App\Models;

use Database\Factories\PurchaseLinkFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** The page of a tool or a supply in a store. */
#[Fillable(['store', 'url', 'position'])]
class PurchaseLink extends Model
{
    /** @use HasFactory<PurchaseLinkFactory> */
    use HasFactory;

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

    /** The store, or the website when no store was chosen. */
    public function label(): string
    {
        return $this->store ?? preg_replace('/^www\./', '', (string) parse_url($this->url, PHP_URL_HOST));
    }
}
