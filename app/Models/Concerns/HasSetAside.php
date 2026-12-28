<?php

namespace App\Models\Concerns;

use App\Models\NeededSupply;
use App\Models\OrderItem;
use App\Models\Project;
use App\Models\StockChange;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Sets stock of a supply aside for the projects that need it. This works together with HasStock, which calls
 * divideStock after every change, so that no more is set aside than there is, and nothing is on an order list
 * that is in stock and free.
 */
trait HasSetAside
{
    /** @var array<string, float> How much went back to the order list of each project, by its name, since this was loaded. */
    private array $backOnOrderLists = [];

    /** @return HasMany<NeededSupply, $this> */
    public function neededSupplies(): HasMany
    {
        return $this->hasMany(NeededSupply::class);
    }

    /** How much is in stock for projects that aren't complete. */
    public function setAside(): float
    {
        return round((float) $this->neededSupplies()->ofOpenProjects()->sum('set_aside'), 3);
    }

    /**
     * Changes how much a project still needs. What is in stock and free is set aside, and the rest goes on its order list.
     * What is on order for it stays on order.
     */
    public function setNeeded(Project $project, float $quantity): void
    {
        $this->changeStock(function () use ($project, $quantity) {
            $this->refuseComplete($project);
            $needed = $this->neededFor($project);
            $rest = max(0.0, round($quantity - $needed->onOrder(), 3));

            $needed->set_aside = min($needed->set_aside, $rest);
            $needed->to_order = round($rest - $needed->set_aside, 3);
            $needed->save();
        });
    }

    /** Adds to what a project needs. */
    public function addNeeded(Project $project, float $quantity): void
    {
        $this->setNeeded($project, round(($this->neededSupplies()->whereBelongsTo($project)->first()?->needed() ?? 0) + $quantity, 3));
    }

    public function removeNeeded(NeededSupply $needed): void
    {
        $this->changeStock(fn () => $needed->delete());
    }

    /** Divides the stock again when something else than the stock changed, such as the status of a project. */
    public function updateSetAside(): void
    {
        $this->changeStock(fn () => null);
    }

    /**
     * What would be missing for other projects when a project uses this much.
     *
     * @param  float  $usedBefore  How much of it this use took already, when it is being changed.
     * @return array<string, float> By the name of the project.
     */
    public function missingForOthers(float $quantity, ?Project $project, float $usedBefore = 0): array
    {
        $others = $this->neededOfOpenProjects()->where('project_id', '!==', $project?->id);

        return $this->shortages($others, round($others->sum('set_aside') - $this->totalStock() - $usedBefore + $quantity, 3))
            ->mapWithKeys(fn (array $shortage) => [$shortage['needed']->project->name => $shortage['quantity']])
            ->all();
    }

    /** What the last changes put back on order lists, such as "2 pcs back on the order list of Desk lamp." Null when nothing was. */
    public function describeBackOnOrderLists(): ?string
    {
        return collect($this->backOnOrderLists)
            ->map(fn (float $quantity, string $project) => "{$this->unit->format($quantity)} back on the order list of {$project}.")
            ->implode(' ') ?: null;
    }

    /** How much to order to have the minimum again, besides what is on order already for the stock itself. */
    public function shortOfMinimum(): float
    {
        if (! $this->isLow()) {
            return 0;
        }

        $forProjects = $this->openOrderItems->sum(fn (OrderItem $item) => $item->neededOnOrder());

        return max(0.0, round($this->minimum_stock - $this->totalStock() - $this->quantityOnOrder() + $forProjects, 3));
    }

    /** The first projects get theirs first. The last ones are the first to miss something. */
    private function divideStock(): void
    {
        $all = $this->neededOfOpenProjects();
        $free = round($this->totalStock() - $all->sum('set_aside'), 3);

        foreach ($this->shortages($all, -$free) as ['needed' => $needed, 'quantity' => $quantity]) {
            $needed->set_aside = round($needed->set_aside - $quantity, 3);
            $needed->to_order = round($needed->to_order + $quantity, 3);
            $needed->save();
            $this->backOnOrderLists[$needed->project->name] = round(($this->backOnOrderLists[$needed->project->name] ?? 0) + $quantity, 3);
        }

        foreach ($all as $needed) {
            $quantity = min($free, $needed->to_order);

            if ($quantity > 0) {
                $needed->set_aside = round($needed->set_aside + $quantity, 3);
                $needed->to_order = round($needed->to_order - $quantity, 3);
                $needed->save();
                $free = round($free - $quantity, 3);
            }
        }
    }

    /**
     * Who misses out when this much isn't there.
     *
     * @param  Collection<int, NeededSupply>  $all
     * @return \Illuminate\Support\Collection<int, array{needed: NeededSupply, quantity: float}>
     */
    private function shortages(Collection $all, float $missing): \Illuminate\Support\Collection
    {
        $shortages = collect();

        foreach ($all->reverse() as $needed) {
            $quantity = min($missing, $needed->set_aside);

            if ($quantity > 0) {
                $shortages->push(['needed' => $needed, 'quantity' => $quantity]);
                $missing = round($missing - $quantity, 3);
            }
        }

        return $shortages;
    }

    /** @return Collection<int, NeededSupply> The oldest first. */
    private function neededOfOpenProjects(): Collection
    {
        return $this->neededSupplies()->ofOpenProjects()->with('project')->orderBy('id')->get();
    }

    private function neededFor(Project $project): NeededSupply
    {
        return $this->neededSupplies()->firstOrCreate(['project_id' => $project->id]);
    }

    /** What a project used, it doesn't need anymore. That starts with what was set aside for it. */
    private function takeOffNeeded(?Project $project, float $quantity, string $batch): void
    {
        $needed = $project === null ? null : $this->neededSupplies()->whereBelongsTo($project)->first();

        if ($needed === null) {
            return;
        }

        $setAside = min($quantity, $needed->set_aside);
        $toOrder = min(round($quantity - $setAside, 3), $needed->to_order);
        $needed->update([
            'set_aside' => round($needed->set_aside - $setAside, 3),
            'to_order' => round($needed->to_order - $toOrder, 3),
        ]);

        $this->stockChanges()->where('batch', $batch)->oldest('id')->first()->update(['needed_quantity' => round($setAside + $toOrder, 3)]);
    }

    /** The opposite, for a use that is about to be undone. */
    private function putBackNeeded(StockChange $use): void
    {
        $quantity = $use->project === null ? 0.0 : (float) $use->batchChanges()->sum('needed_quantity');

        if ($quantity > 0) {
            $this->neededFor($use->project)->increment('set_aside', $quantity);
        }
    }
}
