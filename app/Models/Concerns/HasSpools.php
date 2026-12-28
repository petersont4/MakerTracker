<?php

namespace App\Models\Concerns;

use App\Enums\StockChangeType;
use App\Exceptions\NotEnoughStock;
use App\Models\EmptySpool;
use App\Models\FilamentBrand;
use App\Models\FilamentMaterial;
use App\Models\Project;
use App\Models\Purchase;
use App\Models\Spool;
use App\Models\StockChange;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * The part of a supply that is only for what is measured by weight, length or volume. All of it is on a spool
 * or a roll, or in a bottle, so its stock changes one of those at a time. This works together with HasStock.
 *
 * Filament is one of these, with a brand, a material and a color. Only filament is weighed.
 */
trait HasSpools
{
    /** @return HasMany<Spool, $this> */
    public function spools(): HasMany
    {
        return $this->hasMany(Spool::class);
    }

    /** @return BelongsTo<FilamentBrand, $this> */
    public function filamentBrand(): BelongsTo
    {
        return $this->belongsTo(FilamentBrand::class);
    }

    /** @return BelongsTo<FilamentMaterial, $this> */
    public function filamentMaterial(): BelongsTo
    {
        return $this->belongsTo(FilamentMaterial::class);
    }

    /** Whether each spool, roll or bottle is tracked on its own. Things counted in pieces aren't. */
    public function hasSpools(): bool
    {
        return ! $this->unit->isWhole();
    }

    /** What one is called, such as "spool", "roll" or "bottle". */
    public function container(): string
    {
        return $this->purchasePackage() ?? $this->unit->container();
    }

    public function isFilament(): bool
    {
        return $this->filament_material_id !== null;
    }

    /** What a filament is called, such as "Overture PLA Black". */
    public static function filamentName(?int $brandId, ?int $materialId, ?string $colorName): string
    {
        return collect([
            FilamentBrand::query()->find($brandId)?->name,
            FilamentMaterial::query()->find($materialId)?->name,
            $colorName,
        ])->filter()->implode(' ');
    }

    /**
     * Takes what was used off a spool.
     *
     * @param  ?Purchase  $costPurchase  The purchase whose cost counts. Without one, it is the highest cost.
     */
    public function useFromSpool(Spool $spool, float $quantity, ?string $reason = null, ?Project $project = null, ?Purchase $costPurchase = null): void
    {
        $this->takeOffCurrentSpool($spool, $quantity, StockChangeType::Used, $reason, $project, $costPurchase);
    }

    /** Takes some off a spool without a project. */
    public function shrinkSpool(Spool $spool, float $quantity, ?string $reason = null): void
    {
        $this->takeOffCurrentSpool($spool, $quantity, StockChangeType::Shrink, $reason);
    }

    /**
     * Saves how much is really left. Less than recorded is Shrink. More was found, at no cost.
     *
     * @param  float  $scaleWeight  What the scale shows, with the spool itself.
     * @param  ?string  $reason  Why there is less. It isn't used when there is more.
     * @return float How much more than recorded there was. Below 0 when it was less.
     */
    public function weighSpool(Spool $spool, float $scaleWeight, EmptySpool $emptySpool, ?string $reason = null): float
    {
        $left = round($scaleWeight - $emptySpool->weight, 3);

        if ($left < 0) {
            throw new InvalidArgumentException('A spool can\'t weigh less than when it is empty.');
        }

        $spool->update(['empty_spool_id' => $emptySpool->id]);

        return $this->correctSpool($spool, $left, StockChange::WEIGHED, $reason);
    }

    /**
     * The same as weighing, for a roll or bottle that was measured.
     *
     * @return float How much more than recorded there was. Below 0 when it was less.
     */
    public function countSpool(Spool $spool, float $left, ?string $reason = null): float
    {
        return $this->correctSpool($spool, $left, StockChange::COUNTED, $reason);
    }

    /** Saves that a spool is finished. What was left according to the records is Shrink. */
    public function finishSpool(Spool $spool, ?string $reason = null): void
    {
        $this->correctSpool($spool, 0, StockChange::EMPTIED, $reason);
    }

    public function moveSpool(Spool $spool, ?int $locationId): void
    {
        $this->changeStock(function (string $batch) use ($spool, $locationId) {
            $current = $this->currentSpool($spool);

            if ($current->location_id === $locationId) {
                return;
            }

            // Also when it is empty, so that its history is complete.
            $this->move($current->left(), $current->location_id, $locationId, null, $batch, $current);
            $spool->update(['location_id' => $locationId]);
        });
    }

    private function correctSpool(Spool $spool, float $left, string $usualReason, ?string $reason): float
    {
        $difference = 0.0;

        $this->changeStock(function (string $batch) use ($spool, $left, $usualReason, $reason, &$difference) {
            $spool = $this->currentSpool($spool);
            $difference = round($left - $spool->left(), 3);

            if ($difference < 0) {
                $this->takeOffSpool($spool, -$difference, StockChangeType::Shrink, $reason ?? $usualReason, $batch);
            } elseif ($difference > 0) {
                $this->record(StockChangeType::Found, $difference, $spool->location_id, $usualReason, $batch, spool: $spool);
            }
        });

        return $difference;
    }

    private function takeOffCurrentSpool(Spool $spool, float $quantity, StockChangeType $type, ?string $reason, ?Project $project = null, ?Purchase $costPurchase = null): void
    {
        $this->changeStock(function (string $batch) use ($spool, $quantity, $type, $reason, $project, $costPurchase) {
            $this->refuseComplete($project);
            $spool = $this->currentSpool($spool);

            if ($quantity > $spool->left()) {
                throw NotEnoughStock::onlyAvailable($spool->left(), $this->unit);
            }

            $this->takeOffSpool($spool, $quantity, $type, $reason, $batch, $project, $costPurchase);
            $this->takeOffNeeded($project, $quantity, $batch);
        });
    }

    /**
     * What was bought goes first, and what was found after that. All of it costs as much as the
     * most expensive spool of this supply that has some left, whichever spool it came from, unless
     * another purchase was chosen for that.
     */
    private function takeOffSpool(Spool $spool, float $quantity, StockChangeType $type, ?string $reason, string $batch, ?Project $project = null, ?Purchase $costPurchase = null): void
    {
        $costPurchase ??= $this->mostExpensivePurchaseLeft();
        $bought = min($quantity, $this->leftOfPurchase($spool));
        $found = round($quantity - $bought, 3);

        if ($bought > 0) {
            $this->record($type, -$bought, $spool->location_id, $reason, $batch, $spool->purchase_id, $spool, $costPurchase, $project);
        }

        if ($found > 0) {
            $this->record($type, -$found, $spool->location_id, $reason, $batch, spool: $spool, costPurchase: $costPurchase, project: $project);
        }
    }

    private function mostExpensivePurchaseLeft(): ?Purchase
    {
        return $this->purchases()
            ->whereHas('spools', fn (Builder $query) => $query->notEmpty())
            ->with('supply.purchases')
            ->orderBy('id')
            ->get()
            ->sortByDesc(fn (Purchase $purchase) => $purchase->unitCostWhenUsed())
            ->first();
    }

    /** How much is left on a spool of what was bought, without what was found. */
    private function leftOfPurchase(Spool $spool): float
    {
        return round((float) $spool->stockChanges()->where('purchase_id', $spool->purchase_id)->sum('quantity'), 3);
    }

    /** The spool as it is now, because someone else can have changed it while this one waited. */
    private function currentSpool(Spool $spool): Spool
    {
        return $this->spools()->findOrFail($spool->id);
    }

    private function addSpools(Purchase $purchase, int $count, ?int $locationId): void
    {
        for ($i = 0; $i < $count; $i++) {
            $spool = $this->spools()->create(['purchase_id' => $purchase->id, 'location_id' => $locationId]);
            $this->record(StockChangeType::Purchase, $purchase->containerSize(), $locationId, null, null, $purchase->id, $spool);
        }
    }

    /** Makes the spools of a purchase match it again. New spools go where the last one is. */
    private function correctSpools(Purchase $purchase, int $count): void
    {
        $spools = $purchase->spools()->orderByDesc('id')->get();
        $isUnused = fn (Spool $spool) => $spool->stockChanges()->whereNotIn('type', [StockChangeType::Purchase, StockChangeType::Move])->doesntExist();
        $extra = $spools->filter($isUnused)->take(max(0, $spools->count() - $count));

        if ($spools->count() - $extra->count() > $count) {
            $used = $spools->reject($isUnused)->count();

            throw new NotEnoughStock("{$used} ".Str::plural($this->container(), $used).' of this purchase '.($used === 1 ? 'was' : 'were').' used or counted already. Undo that on the Stock history tab first.');
        }

        // This deletes their stock changes too.
        $extra->each->delete();

        foreach ($spools->diff($extra) as $spool) {
            $entry = $spool->stockChanges()->where('type', StockChangeType::Purchase)->sole();
            $difference = round($purchase->containerSize() - $entry->quantity, 3);

            if ($difference == 0) {
                continue;
            }

            if ($this->leftOfPurchase($spool) + $difference < 0) {
                throw new NotEnoughStock("More than that was already used of {$this->container()} {$spool->number()}. Undo that on the Stock history tab first.");
            }

            $entry->update(['quantity' => $purchase->containerSize()]);

            $this->changeMoves($spool->stockChanges()->where('type', StockChangeType::Move)->orderBy('id')->get(), $difference);
        }

        $this->addSpools($purchase, max(0, $count - $spools->count()), $spools->first()?->location_id);
    }

    /**
     * Only the last change of a spool can be taken back, because later ones were based on it. What was used for
     * a project can also be taken back after it was used again or moved, because that doesn't say how much was left.
     */
    private function undoSpoolChange(StockChange $change): void
    {
        $changes = $change->spool->stockChanges()->where('batch', $change->batch)->orderBy('id')->get();
        $later = $change->spool->stockChanges()->where('id', '>', $changes->max('id'))->orderBy('id')->get();

        if ($change->type === StockChangeType::Used && $change->project_id !== null) {
            $laterMoves = $later->where('type', StockChangeType::Move);
            $later = $later->whereNotIn('type', [StockChangeType::Used, StockChangeType::Move]);
        }

        if ($later->isNotEmpty()) {
            throw new NotEnoughStock("This {$this->container()} was used, counted or moved after that. Undo the later changes first.");
        }

        if ($change->type === StockChangeType::Move) {
            // The first of the two is where it came from.
            $change->spool->update(['location_id' => $changes->first()->location_id]);
        }

        $changes->each->delete();
        $this->changeMoves($laterMoves ?? collect(), -$changes->sum('quantity'));
    }

    /**
     * Moves took everything on the spool along, so they change when there was more on it before.
     *
     * @param  Collection<int, StockChange>  $moves  In the order they were made.
     */
    private function changeMoves(Collection $moves, float $difference): void
    {
        // Of each two, the first is where it came from.
        foreach ($moves->groupBy('batch') as $move) {
            $move->first()->decrement('quantity', $difference);
            $move->last()->increment('quantity', $difference);
        }
    }

    /** Its locations are where its spools are, so nobody has to choose them. When nothing is left, it is the usual one. */
    private function syncSpoolLocations(): void
    {
        $ids = $this->spools()->notEmpty()->whereNotNull('location_id')->distinct()->pluck('location_id')->all();

        $this->locations()->sync($ids === [] ? array_filter([$this->usual_location_id]) : $ids);
        $this->unsetRelation('locations');
    }

    private function refuseSpools(): void
    {
        if ($this->hasSpools()) {
            throw new InvalidArgumentException('This stock changes per spool, roll or bottle. Use the methods in HasSpools.');
        }
    }
}
