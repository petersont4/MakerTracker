<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * One spool of filament, roll of wire, bottle of resin and so on. Adding a purchase makes them, and
 * the methods in HasSpools change how much is left. Its id is the number that people see.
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
        $query->withSum('stockChanges as amount_left', 'quantity');
    }

    /** @param  Builder<static>  $query */
    public function scopeNotEmpty(Builder $query): void
    {
        $query->where(StockChange::query()->selectRaw('coalesce(sum(quantity), 0)')->whereColumn('spool_id', 'spools.id'), '>', 0);
    }

    /** How much is left, in the unit of the supply. */
    public function left(): float
    {
        return round((float) (array_key_exists('amount_left', $this->attributes)
            ? $this->attributes['amount_left']
            : $this->stockChanges()->sum('quantity')), 3);
    }

    public function formattedLeft(): string
    {
        return $this->supply->unit->format($this->left());
    }

    /** What all of it cost, or null when that isn't known. */
    public function cost(): ?float
    {
        $unitCost = $this->purchase->unitCost();

        return $unitCost === null ? null : $unitCost * $this->purchase->containerSize();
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
