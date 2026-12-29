<?php

namespace App\Imports;

use App\Filament\Orders\OrderItemFields;
use App\Models\ImportRow;
use App\Models\Order;
use App\Models\Purchase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * What was ordered: each row is an item, and the rows with the same store and order number are one order.
 * A row without a store, order number and date belongs to the order above it.
 */
class ReceiptsPreview extends Preview
{
    /** What an order can have, besides what its rows are grouped by. */
    private const DETAILS = ['shipping', 'tax', 'expected', 'tracking'];

    /** @var array<string, array{store: string, order_number: ?string, date: ?string, shipping: ?float, tax: ?float, expected: ?string, tracking: ?string, problem: ?string}> */
    private array $orders;

    /** @var array<int, string> The key of the order that each row is on, by the id of the row. */
    private array $orderOfRow;

    protected function makeLines(): Collection
    {
        $this->groupRows();

        return $this->rows->map(function (ImportRow $row) {
            $line = $this->startLine($row, canBeTool: true);
            $order = $this->orders[$this->orderOfRow[$row->id]];
            $line->order = $this->nameOf($order);
            $cost = Values::number($row->value('cost'));
            $size = Values::number($row->value('size'));

            $line->problem ??= match (true) {
                $order['problem'] !== null => $order['problem'],
                $line->quantity <= 0 => 'The quantity has to be more than 0',
                $row->value('cost') !== null && ($cost === null || $cost < 0) => "Cost \"{$row->value('cost')}\" can't be used",
                $row->value('size') !== null && ($size === null || $size <= 0) => "Size \"{$row->value('size')}\" can't be used",
                default => null,
            };

            $line->cost = $cost;
            $this->setPackages($line, $size, $row->value('package_type'));

            return $line;
        });
    }

    protected function storeOf(ImportRow $row): ?string
    {
        return $this->orders[$this->orderOfRow[$row->id]]['store'];
    }

    public function warnings(): array
    {
        $numbers = $this->importedOrders()->pluck('order_number')->filter()->unique(Values::key(...));
        $repeated = $numbers->filter(fn (string $number) => Order::query()->where('order_number', $number)->exists() || Purchase::query()->where('order_number', $number)->exists());

        return [
            ...parent::warnings(),
            ...$repeated->map(fn (string $number) => "Order number {$number} is already in MakerTracker.")->values(),
        ];
    }

    public function save(): void
    {
        foreach ($this->importedOrders() as $key => $details) {
            $order = Order::query()->create([
                'store' => $details['store'],
                'order_number' => $details['order_number'],
                'ordered_on' => $details['date'],
                'expected_on' => $details['expected'],
                'shipping' => $details['shipping'],
                'tax' => $details['tax'],
                'tracking' => $details['tracking'],
            ]);

            foreach ($this->linesOf($key) as $line) {
                $item = $this->itemFor($line);

                // The same as when it is typed in: it is for the projects that need it.
                $order->items()->create([
                    ...OrderItemFields::ids($item),
                    'packages' => $line->quantity,
                    'package_size' => $line->size,
                    'package_cost' => $line->cost,
                ])->orderFor(OrderItemFields::projectsThatNeed($item));
            }
        }
    }

    /**
     * What will be added, to compare with the receipts.
     *
     * @return Collection<string, array{name: string, date: string, items: int, shipping: ?float, tax: ?float, total: float, has_unknown_cost: bool}>
     */
    public function orders(): Collection
    {
        return $this->importedOrders()->map(function (array $order, string $key) {
            $lines = $this->linesOf($key);

            return [
                'name' => $this->nameOf($order),
                'date' => Carbon::parse($order['date'])->isoFormat('ll'),
                'items' => $lines->count(),
                'shipping' => $order['shipping'],
                'tax' => $order['tax'],
                'total' => round($lines->sum(fn (Line $line) => $line->quantity * $line->cost) + $order['shipping'] + $order['tax'], 2),
                'has_unknown_cost' => $lines->contains(fn (Line $line) => $line->cost === null),
            ];
        });
    }

    /** @return Collection<string, array<string, mixed>> The orders with at least one item that isn't skipped. */
    private function importedOrders(): Collection
    {
        $keys = $this->importedLines()->keys()->map(fn (int $rowId) => $this->orderOfRow[$rowId])->unique()->all();

        return collect($this->orders)->only($keys);
    }

    /** @return Collection<int, Line> */
    private function linesOf(string $orderKey): Collection
    {
        return $this->importedLines()->filter(fn (Line $line, int $rowId) => $this->orderOfRow[$rowId] === $orderKey);
    }

    private function groupRows(): void
    {
        $this->orders = $this->orderOfRow = [];
        $rowsOfOrders = [];
        $current = ['store' => null, 'order_number' => null, 'date' => null];

        foreach ($this->rows as $row) {
            $own = array_map(fn (string $column) => $row->value($column), ['store' => 'store', 'order_number' => 'order_number', 'date' => 'date']);
            $current = array_filter($own, fn (mixed $value) => $value !== null) === [] ? $current : $own;

            // An order without a number is told apart by its date.
            $key = Values::key("{$current['store']}|").($current['order_number'] === null ? "|{$current['date']}" : Values::key((string) $current['order_number']));
            $this->orderOfRow[$row->id] = $key;
            $rowsOfOrders[$key]['rows'][] = $row;
            $rowsOfOrders[$key]['order'] ??= $current;
        }

        $this->orders = array_map(fn (array $group) => $this->readOrder($group['order'], collect($group['rows'])), $rowsOfOrders);
    }

    /**
     * @param  array{store: mixed, order_number: mixed, date: mixed}  $order
     * @param  Collection<int, ImportRow>  $rows
     * @return array<string, mixed>
     */
    private function readOrder(array $order, Collection $rows): array
    {
        // These are the same on every row, or only on the first one.
        $values = collect(self::DETAILS)->mapWithKeys(fn (string $column) => [
            $column => $rows->map(fn (ImportRow $row) => $row->value($column))->whereNotNull()->unique()->values(),
        ]);
        $different = $values->filter(fn (Collection $found) => $found->count() > 1)->keys()->first();
        $first = $values->map(fn (Collection $found) => $found->first());
        $date = Values::date($order['date']);
        $dates = $rows->map(fn (ImportRow $row) => $row->value('date'))->whereNotNull()->unique();
        $isAmount = fn (string $column) => $first[$column] === null || (Values::number($first[$column]) ?? -1) >= 0;

        return [
            'store' => (string) $order['store'],
            'order_number' => $order['order_number'] === null ? null : (string) $order['order_number'],
            'date' => $date,
            'shipping' => Values::number($first['shipping']),
            'tax' => Values::number($first['tax']),
            'expected' => Values::date($first['expected']),
            'tracking' => $first['tracking'] === null ? null : (string) $first['tracking'],
            'problem' => match (true) {
                $order['store'] === null => 'No store',
                mb_strlen((string) $order['store']) > 255, mb_strlen((string) $order['order_number']) > 255 => 'The store or order number is too long',
                $order['date'] === null => 'No date',
                $date === null => "Date \"{$order['date']}\" can't be used",
                $date > today()->format('Y-m-d') => 'The date is in the future',
                $dates->count() > 1 => 'This order has more than one date',
                $different !== null => 'This order has more than one '.($different === 'expected' ? 'expected date' : $different),
                ! $isAmount('shipping') => "Shipping \"{$first['shipping']}\" can't be used",
                ! $isAmount('tax') => "Tax \"{$first['tax']}\" can't be used",
                $first['expected'] !== null && Values::date($first['expected']) === null => "Expected date \"{$first['expected']}\" can't be used",
                mb_strlen((string) $first['tracking']) > 2048 => 'The tracking number is too long',
                default => null,
            },
        ];
    }

    /** @param  array<string, mixed>  $order */
    private function nameOf(array $order): string
    {
        return implode(', ', array_filter([$order['store'], $order['order_number'] ?? ($order['date'] === null ? null : Carbon::parse($order['date'])->isoFormat('ll'))]));
    }

    /** Works out how it is packed. What isn't bought in packages is counted loose, so 2 bags of 100 become 200 pieces. */
    private function setPackages(Line $line, ?float $size, int|float|string|null $packageType): void
    {
        $line->packageType = $line->isTool || $line->item !== null || $packageType === null ? null : $this->packageTypeName((string) $packageType);
        $package = $line->item === null ? $line->packageType : $line->item->purchasePackage();

        if ($package === null && $size !== null) {
            $line->quantity = round($line->quantity * $size, 3);
            $line->cost = $line->cost === null ? null : round($line->cost / $size, 4);
        } elseif ($package !== null) {
            $line->size = $size ?? ($line->item === null ? null : OrderItemFields::usualSize($line->item)) ?? 0;
        }

        $line->problem ??= match (true) {
            $line->size <= 0 => "The size of one {$package} is missing",
            $package !== null && $line->quantity != floor($line->quantity) => Str::ucfirst(Str::plural($package)).' need a whole number',
            $line->unit->isWhole() && ($line->quantity != floor($line->quantity) || $line->size != floor($line->size)) => 'Pieces need a whole number',
            default => null,
        };
    }
}
