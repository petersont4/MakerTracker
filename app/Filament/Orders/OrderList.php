<?php

namespace App\Filament\Orders;

use App\Filament\Resources\Orders\OrderResource;
use App\Models\NeededSupply;
use App\Models\Supply;
use Filament\Actions\BulkAction;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Collection;
use Livewire\Component;

/**
 * What has to be ordered. The general list has what is below its minimum stock, and each project has a list of
 * what it needs and isn't in stock. A line on it has a key, such as "supply:12" for the general list and
 * "needed:5" for a NeededSupply of a project.
 */
class OrderList
{
    /** What the general list is called. */
    public const GENERAL = 'General';

    /** @return Collection<string, array{supply: Supply, needed: ?NeededSupply, quantity: float}> By key. The general list comes first. */
    public static function lines(): Collection
    {
        $relations = ['stockPerLocation', 'packageType', 'purchases', 'purchaseLinks', 'openOrderItems.purchases', 'openOrderItems.neededSupplies'];

        $general = Supply::query()->low()->with($relations)->orderBy('name')->get()->toBase()
            ->map(fn (Supply $supply) => ['supply' => $supply, 'needed' => null, 'quantity' => $supply->shortOfMinimum()])
            ->filter(fn (array $line) => $line['quantity'] > 0);

        $projects = NeededSupply::query()->ofOpenProjects()->where('to_order', '>', 0)
            ->with(['project', ...array_map(fn (string $relation) => "supply.{$relation}", $relations)])
            ->get()->toBase()
            ->sortBy([fn (NeededSupply $a, NeededSupply $b) => [$a->project->name, $a->project_id, $a->supply->name] <=> [$b->project->name, $b->project_id, $b->supply->name]])
            ->map(fn (NeededSupply $needed) => ['supply' => $needed->supply, 'needed' => $needed, 'quantity' => $needed->to_order]);

        return $general->concat($projects)->keyBy(fn (array $line) => $line['needed'] === null
            ? "supply:{$line['supply']->id}"
            : self::keyFor($line['needed']));
    }

    public static function keyFor(NeededSupply $needed): string
    {
        return "needed:{$needed->id}";
    }

    /**
     * The items of a new order for these lines. The same supply on several lists becomes one item.
     *
     * @param  array<mixed>  $keys
     * @return list<array<string, mixed>>
     */
    public static function orderItems(array $keys): array
    {
        return self::lines()->only(array_filter($keys, is_string(...)))
            ->groupBy(fn (array $line) => $line['supply']->id)
            ->map(function (Collection $lines) {
                $supply = $lines->first()['supply'];
                $quantity = round($lines->sum('quantity'), 3);
                $hasPackage = $supply->purchasePackage() !== null;
                $size = $hasPackage ? OrderItemFields::usualSize($supply) : null;

                return [
                    'item' => OrderItemFields::key($supply),
                    // Whole packages, which can be more than what is needed. Unknown when nobody knows what is in one.
                    'packages' => match (true) {
                        ! $hasPackage => $supply->unit->isWhole() ? ceil($quantity) : $quantity,
                        $size === null => null,
                        default => ceil(round($quantity / $size, 6)),
                    },
                    'package_size' => $size,
                    'package_cost' => null,
                    'needed' => $lines->pluck('needed')->filter()->map(fn (NeededSupply $needed) => (string) $needed->id)->values()->all(),
                ];
            })
            ->values()
            ->all();
    }

    /** @param  callable(Collection<array-key, mixed>): array<string>  $keys  Gives the keys of the lines that are checked. */
    public static function createOrder(callable $keys): BulkAction
    {
        return BulkAction::make('createOrder')
            ->label('Create order')
            ->icon(Heroicon::OutlinedTruck)
            ->action(fn (Component $livewire, Collection $records) => $livewire->redirect(
                OrderResource::getUrl('create', ['list' => $keys($records)]),
            ));
    }
}
