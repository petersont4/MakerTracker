<?php

namespace App\Support;

use App\Models\ExpectedHours;
use App\Models\NeededSupply;
use App\Models\Project;
use App\Models\ProjectCharge;
use App\Models\StockChange;
use App\Models\Supply;
use App\Models\TimeEntry;
use App\Models\Tool;
use Illuminate\Support\Collection;

/**
 * Works out what a customer pays for a project. While the project is open, that includes the supplies it still
 * needs and the hours that are still expected. Once it is complete, it is only what was really used.
 */
class ProjectPrice
{
    private readonly bool $isComplete;

    public function __construct(private readonly Project $project)
    {
        $this->isComplete = $project->isComplete();
        $project->load([
            ...Project::COST_RELATIONS,
            'stockChanges.supply',
            'neededSupplies' => fn ($query) => $query->stillNeeded(),
            'neededSupplies.supply.purchases',
            'neededSupplies.orderItems',
            'expectedHours.printer',
            'charges',
        ]);
    }

    /** @return Collection<int, PriceLine> */
    public function lines(): Collection
    {
        return collect([
            ...$this->materials(),
            ...array_filter([$this->labor()]),
            ...$this->printerHours(),
            ...$this->project->charges->map(fn (ProjectCharge $charge) => new PriceLine($charge->description, null, $charge->amount)),
        ]);
    }

    /** @return Collection<int, PriceLine> One for each supply, however many times it was used. */
    private function materials(): Collection
    {
        $used = $this->project->stockChanges->groupBy('supply_id');
        $needed = $this->isComplete ? collect() : $this->project->neededSupplies->keyBy('supply_id');

        return $used->keys()->merge($needed->keys())->unique()
            ->map(fn (int $id) => $this->material($used->get($id, collect()), $needed->get($id)))
            ->sortBy('description', SORT_NATURAL | SORT_FLAG_CASE)
            ->values();
    }

    /** @param  Collection<int, StockChange>  $uses */
    private function material(Collection $uses, ?NeededSupply $needed): PriceLine
    {
        /** @var Supply $supply */
        $supply = $needed->supply ?? $uses->first()->supply;
        $costs = $uses->map(fn (StockChange $change) => $change->cost());
        $quantity = abs($uses->sum('quantity'));

        if ($needed !== null) {
            $unitCost = $supply->nextUnitCost();
            $costs->push($unitCost === null ? null : $needed->needed() * $unitCost);
            $quantity += $needed->needed();
        }

        return new PriceLine(
            $supply->name,
            $supply->unit->format(round($quantity, 3)),
            round($costs->sum() * (1 + $this->project->markup() / 100), 2),
            $costs->containsStrict(null),
        );
    }

    private function labor(): ?PriceLine
    {
        $minutes = (int) $this->project->timeEntries->whereNull('tool_id')->sum('minutes') + $this->minutesLeft(null);

        return $minutes === 0 ? null : $this->time('Labor', [[$minutes, $this->project->laborRate()]]);
    }

    /** @return Collection<int, PriceLine> One for each printer. */
    private function printerHours(): Collection
    {
        $entries = $this->project->timeEntries->whereNotNull('tool_id');

        return $entries->pluck('printer')
            ->merge($this->isComplete ? [] : $this->project->expectedHours->pluck('printer')->filter())
            ->unique('id')
            ->sortBy('name', SORT_NATURAL | SORT_FLAG_CASE)
            ->map(fn (Tool $printer) => $this->time($printer->name, [
                ...$entries->where('tool_id', $printer->id)->map(fn (TimeEntry $entry) => [$entry->minutes, $entry->rate()]),
                [$this->minutesLeft($printer), $printer->hourly_rate],
            ]))
            ->values();
    }

    /** What is expected on top of the hours that were logged. */
    private function minutesLeft(?Tool $printer): int
    {
        return $this->isComplete ? 0 : (int) $this->project->expectedHours
            ->where('tool_id', $printer?->id)
            ->sum(fn (ExpectedHours $expected) => $expected->minutesLeft());
    }

    /** @param  list<array{int, ?float}>  $parts  Minutes, each with what an hour costs. */
    private function time(string $description, array $parts): PriceLine
    {
        // Added up per rate before rounding, so that the hours times the rate is what the line says.
        $perRate = collect($parts)
            ->filter(fn (array $part) => $part[0] > 0)
            ->groupBy(fn (array $part) => (string) $part[1])
            ->map(fn (Collection $parts) => ['minutes' => $parts->sum(0), 'rate' => $parts[0][1]]);
        $time = TimeEntry::format($perRate->sum('minutes'));
        $rate = $perRate->count() === 1 ? $perRate->first()['rate'] : null;

        return new PriceLine(
            $description,
            $rate === null ? $time : "{$time} at ".Money::perUnit($rate).' per hour',
            round($perRate->sum(fn (array $part) => round($part['minutes'] / 60 * ($part['rate'] ?? 0), 2)), 2),
            $perRate->contains(fn (array $part) => $part['rate'] === null),
        );
    }
}
