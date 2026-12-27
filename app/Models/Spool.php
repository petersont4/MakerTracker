<?php

namespace App\Models;

use App\Enums\Unit;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * One spool of filament. Adding a purchase of filament makes its spools, and the methods
 * in HasSpools change how much is left. Its id is the number that people see.
 *
 * How much is left is never stored: it is what its stock changes add up to.
 */
#[Fillable(['purchase_id', 'location_id', 'empty_spool_id'])]
class Spool extends Model
{
    /** @return BelongsTo<Supply, $this> */
    public function supply(): BelongsTo
    {
        return $this->belongsTo(Supply::class);
    }

    /** @return BelongsTo<Purchase, $this> */
    public function purchase(): BelongsTo
    {
        return $this->belongsTo(Purchase::class);
    }

    /** @return BelongsTo<Location, $this> */
    public function location(): BelongsTo
    {
        return $this->belongsTo(Location::class);
    }

    /** @return BelongsTo<EmptySpool, $this> */
    public function emptySpool(): BelongsTo
    {
        return $this->belongsTo(EmptySpool::class);
    }

    /** @return HasMany<StockChange, $this> */
    public function stockChanges(): HasMany
    {
        return $this->hasMany(StockChange::class);
    }

    /**
     * Loads how much is left of each spool along with a list of them.
     *
     * @param  Builder<static>  $query
     */
    public function scopeWithLeft(Builder $query): void
    {
        $query->withSum('stockChanges as grams_left', 'quantity');
    }

    /** @param  Builder<static>  $query */
    public function scopeNotEmpty(Builder $query): void
    {
        $query->where(StockChange::query()->selectRaw('coalesce(sum(quantity), 0)')->whereColumn('spool_id', 'spools.id'), '>', 0);
    }

    /** The grams of filament on it. */
    public function left(): float
    {
        return round((float) (array_key_exists('grams_left', $this->attributes)
            ? $this->attributes['grams_left']
            : $this->stockChanges()->sum('quantity')), 3);
    }

    public function formattedLeft(): string
    {
        return Unit::Grams->format($this->left());
    }

    /** Such as "#12". */
    public function number(): string
    {
        return "#{$this->id}";
    }

    /** Such as "Overture PLA Black #12". */
    public function fullName(): string
    {
        return "{$this->supply->name} {$this->number()}";
    }
}
