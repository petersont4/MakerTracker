<?php

namespace App\Models;

use App\Enums\StockChangeType;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Some of a supply that went into a location, or out of it when the quantity is below 0.
 * HasStock and HasSpools make these, so that they always add up. Don't create them in another way.
 */
#[Fillable(['location_id', 'purchase_id', 'spool_id', 'cost_purchase_id', 'project_id', 'needed_quantity', 'type', 'quantity', 'reason', 'batch', 'user_id'])]
class StockChange extends Model
{
    /** The reason of what a count changed when no other was given, and of a move that made up for a changed purchase. */
    public const COUNTED = 'Count';

    /** The same for a spool that was weighed or marked as empty. */
    public const WEIGHED = 'Weighed';

    public const EMPTIED = 'Empty';

    /** What was gone already when stock was divided into rolls and bottles. */
    public const USED_BEFORE = 'Used before';

    public const PURCHASE_CHANGED = 'Purchase changed';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'type' => StockChangeType::class,
            'quantity' => 'float',
            'needed_quantity' => 'float',
        ];
    }

    /** @return BelongsTo<Supply, $this> */
    public function supply(): BelongsTo
    {
        return $this->belongsTo(Supply::class);
    }

    /** @return BelongsTo<Location, $this> */
    public function location(): BelongsTo
    {
        return $this->belongsTo(Location::class);
    }

    /** @return BelongsTo<Purchase, $this> */
    public function purchase(): BelongsTo
    {
        return $this->belongsTo(Purchase::class);
    }

    /**
     * The purchase whose cost counts, when that can be another one than it came from. Without it, that one counts.
     *
     * @return BelongsTo<Purchase, $this>
     */
    public function costPurchase(): BelongsTo
    {
        return $this->belongsTo(Purchase::class);
    }

    /**
     * The spool, for filament.
     *
     * @return BelongsTo<Spool, $this>
     */
    public function spool(): BelongsTo
    {
        return $this->belongsTo(Spool::class);
    }

    /**
     * What it was used for.
     *
     * @return BelongsTo<Project, $this>
     */
    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Everything that was changed in the same go, this one included. One use takes from several purchases when
     * the first doesn't have enough left.
     *
     * @return HasMany<StockChange, $this>
     */
    public function batchChanges(): HasMany
    {
        return $this->hasMany(self::class, 'batch', 'batch');
    }

    /** How much went out in the same go. */
    public function batchQuantity(): float
    {
        return round(abs($this->batchChanges->sum('quantity')), 3);
    }

    /** What that cost, or null when that isn't known. */
    public function batchCost(): ?float
    {
        $costs = $this->batchChanges->map->cost();

        return $costs->containsStrict(null) ? null : $costs->sum();
    }

    /** What went in or out has cost. Null for a move, and when the supply has no known cost at all. */
    public function cost(): ?float
    {
        if (! $this->canHaveCost()) {
            return null;
        }

        $purchase = $this->costPurchase ?? $this->purchase;

        // Without a purchase it was found, which is free.
        $unitCost = $purchase === null ? 0.0 : $purchase->unitCostWhenUsed();

        return $unitCost === null ? null : abs($this->quantity) * $unitCost;
    }

    public function canHaveCost(): bool
    {
        return $this->type !== StockChangeType::Move;
    }

    /** A purchase is changed or deleted in the list of purchases instead. */
    public function canBeUndone(): bool
    {
        return $this->type !== StockChangeType::Purchase;
    }
}
