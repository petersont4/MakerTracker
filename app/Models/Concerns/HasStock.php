<?php

namespace App\Models\Concerns;

use App\Enums\StockChangeType;
use App\Exceptions\NotEnoughStock;
use App\Exceptions\ProjectIsComplete;
use App\Models\Location;
use App\Models\Project;
use App\Models\Purchase;
use App\Models\Spool;
use App\Models\StockChange;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Counts how much there is in each location. A location id of null means no location.
 *
 * The stock is what all stock changes add up to, in two ways: per location, and per purchase.
 * What is left of each purchase decides what something costs when it is taken out.
 *
 * What is measured, such as wire, also has a spool on each stock change. HasSpools has the methods to change those.
 */
trait HasStock
{
    /** Off while a use is replaced by another one, because its stock isn't free in between. */
    private bool $dividesStock = true;

    /** @return HasMany<StockChange, $this> */
    public function stockChanges(): HasMany
    {
        return $this->hasMany(StockChange::class);
    }

    /**
     * How much there is in each location, as one record per location. It can be loaded for a whole list at once.
     *
     * @return HasMany<StockChange, $this>
     */
    public function stockPerLocation(): HasMany
    {
        return $this->stockChanges()
            ->select('supply_id', 'location_id')
            ->selectRaw('sum(quantity) as quantity')
            ->groupBy('supply_id', 'location_id');
    }

    public function stockAt(?int $locationId): float
    {
        return round($this->stockPerLocation->firstWhere('location_id', $locationId)?->quantity ?? 0, 3);
    }

    public function totalStock(): float
    {
        return round($this->stockPerLocation->sum('quantity'), 3);
    }

    public function isLow(): bool
    {
        return $this->minimum_stock !== null && $this->totalStock() < $this->minimum_stock;
    }

    /** @param  Builder<static>  $query */
    public function scopeLow(Builder $query): void
    {
        $query->where('minimum_stock', '>', StockChange::query()
            ->selectRaw('coalesce(sum(quantity), 0)')
            ->whereColumn('supply_id', 'supplies.id'));
    }

    /**
     * What one will probably cost when it is used next: the highest cost of what is in stock, or without any stock,
     * the highest cost it was ever bought at. Null when that isn't known.
     */
    public function nextUnitCost(): ?float
    {
        $inStock = $this->hasSpools()
            ? $this->mostExpensivePurchaseLeft()?->id
            : collect($this->leftPerPurchase())->filter(fn (float $left, int|string $id) => $left > 0 && $id !== '')->keys()->first();
        $purchases = $this->purchases()->with('supply.purchases')->get();

        return $purchases->find($inStock)?->unitCostWhenUsed() ?? $purchases->map->unitCost()->max();
    }

    /** Takes some out without a project. The most expensive goes first. */
    public function shrink(float $quantity, ?int $locationId, ?string $reason = null): void
    {
        $this->refuseSpools();
        $this->changeStock(fn (string $batch) => $this->takeOut(StockChangeType::Shrink, $quantity, $locationId, $reason, $batch));
    }

    /**
     * Takes out what is used for a project. The most expensive goes first.
     *
     * @param  ?Purchase  $costPurchase  Makes all of it cost as much as this purchase, which then goes first.
     */
    public function useStock(float $quantity, ?int $locationId, Project $project, ?Purchase $costPurchase = null, ?string $reason = null): void
    {
        $this->refuseSpools();
        $this->changeStock(function (string $batch) use ($quantity, $locationId, $project, $costPurchase, $reason) {
            $this->refuseComplete($project);
            $this->takeOut(StockChangeType::Used, $quantity, $locationId, $reason, $batch, $project, $costPurchase);
            $this->takeOffNeeded($project, $quantity, $batch);
        });
    }

    /**
     * Corrects something that was used for a project, also from a spool. It keeps its date and location. When
     * less was used, the rest goes back into stock.
     *
     * @param  ?Purchase  $costPurchase  The purchase whose cost counts. Without one, it is the highest cost.
     */
    public function changeUse(StockChange $use, float $quantity, ?Purchase $costPurchase, ?string $reason): void
    {
        DB::transaction(function () use ($use, $quantity, $costPurchase, $reason) {
            $this->refuseComplete($use->project);
            $isSameQuantity = round($quantity, 3) === $use->batchQuantity();

            // What a spool costs doesn't depend on what is left of each purchase, so its stock stays as it is.
            if ($isSameQuantity && $use->spool !== null) {
                $use->batchChanges()->update([
                    'cost_purchase_id' => ($costPurchase ?? $this->mostExpensivePurchaseLeft() ?? $use->costPurchase)?->id,
                    'reason' => $reason,
                ]);

                return;
            }

            if ($isSameQuantity && $use->cost_purchase_id === $costPurchase?->id) {
                $use->batchChanges()->update(['reason' => $reason]);

                return;
            }

            $this->dividesStock = false;

            try {
                $this->undoStockChange($use);
            } finally {
                $this->dividesStock = true;
            }

            $use->spool === null
                ? $this->useStock($quantity, $use->location_id, $use->project, $costPurchase, $reason)
                : $this->useFromSpool($use->spool, $quantity, $reason, $use->project, $costPurchase);

            $this->stockChanges()->latest('id')->first()->batchChanges()->update(['created_at' => $use->created_at]);
        });
    }

    /**
     * Saves how much there really is in a location. Less is Shrink. More comes from the stock
     * without a location first, and what is still missing after that was found, at no cost.
     *
     * @param  ?string  $reason  Why there is less. It isn't used when there is more.
     * @return array<string, float> How much there was of each StockChangeType. Empty when the count was right.
     */
    public function countStock(float $counted, ?int $locationId, ?string $reason = null): array
    {
        $this->refuseSpools();
        $changes = [];

        $this->changeStock(function (string $batch) use ($counted, $locationId, $reason, &$changes) {
            $difference = round($counted - $this->stockAt($locationId), 3);

            if ($difference < 0) {
                $this->takeOut(StockChangeType::Shrink, -$difference, $locationId, $reason ?? StockChange::COUNTED, $batch);
                $changes[StockChangeType::Shrink->value] = -$difference;

                return;
            }

            $moved = $locationId === null ? 0.0 : min($difference, $this->stockAt(null));
            $found = round($difference - $moved, 3);

            if ($moved > 0) {
                $this->move($moved, null, $locationId, StockChange::COUNTED, $batch);
                $changes[StockChangeType::Move->value] = $moved;
            }

            if ($found > 0) {
                $this->record(StockChangeType::Found, $found, $locationId, StockChange::COUNTED, $batch);
                $changes[StockChangeType::Found->value] = $found;
            }
        });

        return $changes;
    }

    public function moveStock(float $quantity, ?int $fromLocationId, ?int $toLocationId): void
    {
        $this->refuseSpools();
        $this->changeStock(function (string $batch) use ($quantity, $fromLocationId, $toLocationId) {
            $this->refuseMoreThanAt($quantity, $fromLocationId);
            $this->move($quantity, $fromLocationId, $toLocationId, null, $batch);
        });
    }

    /** Takes back a change, with everything that was changed in the same go. */
    public function undoStockChange(StockChange $change): void
    {
        $this->changeStock(function () use ($change) {
            $this->refuseComplete($change->project);
            $this->putBackNeeded($change);

            if ($change->spool !== null) {
                $this->undoSpoolChange($change);

                return;
            }

            $this->stockChanges()->whereNotNull('batch')->where('batch', $change->batch)->delete();
            $this->unsetRelation('stockPerLocation');

            if ($this->stockPerLocation->contains(fn (StockChange $stock) => round($stock->quantity, 3) < 0) || min([0, ...$this->leftPerPurchase()]) < 0) {
                throw new NotEnoughStock('Some of it was used, moved or counted after that. Undo the later changes first.');
            }
        });
    }

    /** Puts a new purchase in stock: in the only location there is, or without a location. Spools, rolls and bottles are made here. */
    public function addPurchaseToStock(Purchase $purchase): void
    {
        if ($this->hasSpools()) {
            $this->changeStock(fn () => $this->addSpools($purchase, $purchase->containerCount(), $this->usualLocationId()));

            return;
        }

        $this->changeStock(fn () => $this->stockChanges()->create([
            'type' => StockChangeType::Purchase,
            'purchase_id' => $purchase->id,
            'location_id' => $this->usualLocationId(),
            'quantity' => $purchase->totalQuantity(),
            'user_id' => auth()->id(),
        ]));
    }

    /** Puts a purchase that was just added in another location than the usual one. */
    public function placePurchase(Purchase $purchase, ?int $locationId): void
    {
        $this->changeStock(function () use ($purchase, $locationId) {
            // There is one for each spool, roll or bottle.
            $purchase->stockEntry()->update(['location_id' => $locationId]);
            $purchase->spools()->update(['location_id' => $locationId]);

            // The next ones probably go there too.
            if ($this->hasSpools() && $this->usual_location_id === null) {
                $this->update(['usual_location_id' => $locationId]);
            }
        });
    }

    /** Changes how much of a purchase came in. An amount of 0 means that it is about to be deleted. */
    public function correctPurchase(Purchase $purchase, float $quantity): void
    {
        if ($this->hasSpools()) {
            $this->changeStock(fn () => $this->correctSpools($purchase, $quantity == 0 ? 0 : $purchase->containerCount()));

            return;
        }

        $this->changeStock(function (string $batch) use ($purchase, $quantity) {
            $entry = $purchase->stockEntry()->sole();
            $used = round($entry->quantity - ($this->leftPerPurchase()[$purchase->id] ?? 0), 3);

            if ($quantity < $used) {
                throw new NotEnoughStock("{$this->unit->format($used)} of this purchase went out of stock already. Undo that on the Stock history tab first.");
            }

            // When it was moved since, it is brought back first, starting with the location that has the most.
            $missing = round($entry->quantity - $quantity - $this->stockAt($entry->location_id), 3);

            foreach ($this->stockPerLocation->where('location_id', '!==', $entry->location_id)->sortByDesc('quantity') as $stock) {
                if ($missing <= 0) {
                    break;
                }

                $moved = min($missing, round($stock->quantity, 3));
                $this->move($moved, $stock->location_id, $entry->location_id, StockChange::PURCHASE_CHANGED, $batch);
                $missing = round($missing - $moved, 3);
            }

            $entry->update(['quantity' => $quantity]);
        });
    }

    /**
     * How much there is in every location it has, also when that is nothing. Stock without a location comes last.
     *
     * @return list<array{location: ?Location, quantity: float}>
     */
    public function stockList(): array
    {
        $stock = $this->locations
            ->sortBy(fn (Location $location) => $location->fullNameWithPosition(), SORT_NATURAL | SORT_FLAG_CASE)
            ->map(fn (Location $location) => ['location' => $location, 'quantity' => $this->stockAt($location->id)])
            ->values()
            ->all();

        if ($stock === [] || $this->stockAt(null) != 0) {
            $stock[] = ['location' => null, 'quantity' => $this->stockAt(null)];
        }

        return $stock;
    }

    /** @param  Closure(string): mixed  $change  Gets the batch that its changes belong to. */
    private function changeStock(Closure $change): void
    {
        DB::transaction(function () use ($change) {
            // Two people changing the same supply wait for each other, so neither uses an old count.
            static::query()->whereKey($this->id)->lockForUpdate()->first();
            $this->unsetRelation('stockPerLocation');

            $change((string) Str::ulid());

            $this->unsetRelation('stockPerLocation');

            if ($this->dividesStock) {
                $this->divideStock();
            }

            if ($this->hasSpools()) {
                $this->syncSpoolLocations();

                return;
            }

            // Every location with stock is one of its locations.
            $this->locations()->syncWithoutDetaching($this->stockPerLocation->where('quantity', '!=', 0)->pluck('location_id')->filter()->all());
            $this->unsetRelation('locations');
        });
    }

    private function takeOut(StockChangeType $type, float $quantity, ?int $locationId, ?string $reason, string $batch, ?Project $project = null, ?Purchase $costPurchase = null): void
    {
        $this->refuseMoreThanAt($quantity, $locationId);
        $leftPerPurchase = $this->leftPerPurchase();

        if ($costPurchase !== null) {
            $leftPerPurchase = [$costPurchase->id => $leftPerPurchase[$costPurchase->id]] + $leftPerPurchase;
        }

        foreach ($leftPerPurchase as $purchaseId => $left) {
            $taken = min($quantity, $left);

            if ($taken > 0) {
                // The key is empty for what was found.
                $this->record($type, -$taken, $locationId, $reason, $batch, $purchaseId === '' ? null : $purchaseId, costPurchase: $costPurchase, project: $project);
                $quantity = round($quantity - $taken, 3);
            }
        }
    }

    private function refuseComplete(?Project $project): void
    {
        // Asked again, because the project can have been completed in the meantime.
        if ($project?->fresh()->isComplete()) {
            throw new ProjectIsComplete($project);
        }
    }

    private function refuseMoreThanAt(float $quantity, ?int $locationId): void
    {
        if ($quantity > $this->stockAt($locationId)) {
            throw NotEnoughStock::onlyAvailable($this->stockAt($locationId), $this->unit);
        }
    }

    /**
     * How much is left of each purchase, by id. The highest cost comes first, and
     * what was found last, with an empty key.
     *
     * @return array<int|string, float>
     */
    private function leftPerPurchase(): array
    {
        $left = $this->stockChanges()
            ->toBase()
            ->select('purchase_id')
            ->selectRaw('sum(quantity) as quantity')
            ->groupBy('purchase_id')
            ->pluck('quantity', 'purchase_id');

        // A purchase without a cost counts as the highest one, so it comes right after that.
        return $this->purchases()->with('supply.purchases')->orderBy('id')->get()
            ->sortBy(fn (Purchase $purchase) => $purchase->unitCost() === null)
            ->sortByDesc(fn (Purchase $purchase) => $purchase->unitCostWhenUsed())
            ->pluck('id')
            ->push('')
            ->mapWithKeys(fn (int|string $id) => [$id => round((float) ($left[$id] ?? 0), 3)])
            ->all();
    }

    private function move(float $quantity, ?int $fromLocationId, ?int $toLocationId, ?string $reason, string $batch, ?Spool $spool = null): void
    {
        $this->record(StockChangeType::Move, 0 - $quantity, $fromLocationId, $reason, $batch, spool: $spool);
        $this->record(StockChangeType::Move, $quantity, $toLocationId, $reason, $batch, spool: $spool);
    }

    private function record(StockChangeType $type, float $quantity, ?int $locationId, ?string $reason, ?string $batch, ?int $purchaseId = null, ?Spool $spool = null, ?Purchase $costPurchase = null, ?Project $project = null): void
    {
        $this->stockChanges()->create([
            'type' => $type,
            'quantity' => $quantity,
            'location_id' => $locationId,
            'purchase_id' => $purchaseId,
            'spool_id' => $spool?->id,
            'cost_purchase_id' => $costPurchase?->id,
            'project_id' => $project?->id,
            'reason' => $reason,
            'batch' => $batch,
            'user_id' => auth()->id(),
        ]);
    }
}
