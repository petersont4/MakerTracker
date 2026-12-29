<?php

namespace App\Mcp;

use App\Models\Customer;
use App\Models\ExpectedHours;
use App\Models\Invoice;
use App\Models\Location;
use App\Models\NeededSupply;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Project;
use App\Models\Purchase;
use App\Models\Spool;
use App\Models\StockChange;
use App\Models\Supply;
use App\Models\TimeEntry;
use App\Models\Tool;

/** What Claude gets to see of each record. */
class Present
{
    /** What a list of supplies has to load. */
    public const SUPPLY_RELATIONS = ['category', 'packageType', 'stockPerLocation', 'locations.parent.parent', 'openOrderItems.purchases'];

    /** What a list of orders has to load. */
    public const ORDER_RELATIONS = ['items.purchases', 'items.supply.packageType', 'items.tool', 'items.neededSupplies.project'];

    /** @return array<string, mixed> */
    public static function supply(Supply $supply): array
    {
        return [
            'id' => $supply->id,
            'name' => $supply->name,
            'category' => $supply->category?->name,
            'unit' => $supply->unit->value,
            'package_type' => $supply->purchasePackage(),
            'in_stock' => $supply->totalStock(),
            'minimum_stock' => $supply->minimum_stock,
            'is_low' => $supply->isLow(),
            'on_order' => $supply->quantityOnOrder(),
            'locations' => $supply->locationNames()->all(),
        ];
    }

    /** @return array<string, mixed> */
    public static function supplyDetails(Supply $supply): array
    {
        $supply->refresh()->load([...self::SUPPLY_RELATIONS, 'purchases', 'usualLocation.parent.parent', 'filamentBrand.emptySpools', 'filamentMaterial', 'openOrderItems.order']);

        return [
            ...self::supply($supply),
            ...$supply->isFilament() ? [
                'filament' => [
                    'brand' => $supply->filamentBrand?->name,
                    'material' => $supply->filamentMaterial?->name,
                    'color' => $supply->color_name,
                    'color_hex' => $supply->color_hex,
                ],
            ] : [],
            'notes' => $supply->notes,
            'cost_when_used_next' => $supply->nextUnitCost(),
            'set_aside_for_projects' => $supply->setAside(),
            ...$supply->hasSpools() ? [
                'location_of_new_ones' => self::place($supply->usualLocation),
                $supply->container().'s' => $supply->spools()->withLeft()->notEmpty()->with('location.parent.parent')->orderBy('id')->get()
                    ->map(fn (Spool $spool) => self::spool($spool, $supply))->all(),
            ] : [
                'stock_per_location' => array_map(fn (array $stock) => [
                    'location' => self::place($stock['location']),
                    'quantity' => $stock['quantity'],
                ], $supply->stockList()),
            ],
            'needed_for' => $supply->neededSupplies()->ofOpenProjects()->stillNeeded()->with(['project', 'orderItems'])->get()
                ->map(fn (NeededSupply $needed) => ['project_id' => $needed->project_id, 'project' => $needed->project->name, ...self::neededAmounts($needed)])->all(),
            'open_orders' => $supply->openOrderItems->map(fn (OrderItem $item) => [
                'order_id' => $item->order_id,
                'order' => $item->order->name(),
                'on_order' => $item->describe($item->packagesOnOrder()),
            ])->all(),
            'purchases' => self::purchases($supply),
        ];
    }

    /** @return array<string, mixed> */
    public static function spool(Spool $spool, Supply $supply): array
    {
        return [
            'spool_id' => $spool->id,
            'number' => $spool->number(),
            'left' => $spool->left(),
            'unit' => $supply->unit->value,
            'location' => self::place($spool->location),
        ];
    }

    /** @return array<string, mixed> */
    public static function tool(Tool $tool): array
    {
        return [
            'id' => $tool->id,
            'name' => $tool->name,
            'is_printer' => $tool->is_printer ?? false,
            'hourly_rate' => $tool->hourly_rate,
            'locations' => $tool->locationNames()->all(),
        ];
    }

    /** @return array<string, mixed> */
    public static function toolDetails(Tool $tool): array
    {
        $tool->refresh()->load(['locations.parent.parent', 'purchases', 'projects', 'openOrderItems.order', 'openOrderItems.purchases']);

        return [
            ...self::tool($tool),
            'notes' => $tool->notes,
            'on_order' => $tool->quantityOnOrder(),
            'projects' => $tool->projects->map->only(['id', 'name'])->all(),
            'purchases' => self::purchases($tool),
        ];
    }

    /** @return list<array<string, mixed>> The newest first. */
    private static function purchases(Tool|Supply $item): array
    {
        return array_values($item->purchases->sortByDesc('id')->map(fn (Purchase $purchase) => self::purchase($purchase, $item))->all());
    }

    /** @return array<string, mixed> */
    public static function purchase(Purchase $purchase, Tool|Supply $item): array
    {
        return [
            'purchase_id' => $purchase->id,
            'bought' => $item->describeQuantity($purchase->packages, $purchase->package_size),
            'cost_'.str_replace(' ', '_', $item->costLabel()) => $purchase->package_cost,
            'store' => $purchase->store,
            'order_number' => $purchase->order_number,
            'date' => $purchase->purchased_on?->toDateString(),
            'is_from_order' => $purchase->order_item_id !== null,
        ];
    }

    /** @return array{id: int, name: string}|null */
    public static function place(?Location $location): ?array
    {
        return $location === null ? null : ['id' => $location->id, 'name' => $location->fullNameWithPosition()];
    }

    /** @return array<string, mixed> */
    public static function location(Location $location): array
    {
        return [
            'id' => $location->id,
            'name' => $location->fullNameWithPosition(),
            'type' => $location->type->value,
            'parent_id' => $location->parent_id,
            ...$location->type->isOnGrid() ? $location->only(['row', 'column', 'width', 'height']) : [],
            ...$location->hasGrid() ? $location->only(['grid_columns', 'grid_rows']) : [],
            ...$location->color === null ? [] : ['color' => $location->color],
        ];
    }

    /** @return array<string, mixed> */
    public static function order(Order $order): array
    {
        return [
            'id' => $order->id,
            'store' => $order->store,
            'order_number' => $order->order_number,
            'date' => $order->ordered_on->toDateString(),
            'expected_on' => $order->expected_on?->toDateString(),
            'status' => $order->status()->getLabel(),
            'is_late' => $order->isLate(),
            'total' => $order->total(),
        ];
    }

    /** @return array<string, mixed> */
    public static function orderDetails(Order $order): array
    {
        $order->refresh()->load(self::ORDER_RELATIONS);

        return [
            ...self::order($order),
            'tracking' => $order->tracking,
            'shipping' => $order->shipping,
            'tax' => $order->tax,
            'notes' => $order->notes,
            'items' => $order->items->map(fn (OrderItem $item) => [
                'order_item_id' => $item->id,
                'supply_id' => $item->supply_id,
                'tool_id' => $item->tool_id,
                'name' => $item->name(),
                'status' => $item->status()->getLabel(),
                'ordered' => $item->describe($item->packages),
                'still_on_order' => $item->packagesOnOrder(),
                'canceled' => $item->canceled_packages,
                'cancel_note' => $item->cancel_note,
                'cost' => $item->package_cost,
                'cost_with_shipping_and_tax' => $order->costWithExtras($item),
                'for_projects' => $item->neededSupplies->pluck('project.name')->all(),
            ])->all(),
        ];
    }

    /** @return array<string, mixed> */
    public static function customer(Customer $customer): array
    {
        return $customer->only(['id', 'name', 'email', 'phone', 'address', 'notes']);
    }

    /** @return array<string, mixed> */
    public static function project(Project $project): array
    {
        return [
            'id' => $project->id,
            'name' => $project->name,
            'customer' => $project->customer->name ?? Project::NO_CUSTOMER,
            'status' => $project->status->name,
            'is_complete' => $project->isComplete(),
        ];
    }

    /** @return array<string, mixed> */
    public static function projectDetails(Project $project): array
    {
        $project = $project->fresh([
            ...Project::COST_RELATIONS, 'customer', 'status', 'tools', 'charges', 'payments.method', 'invoice.lines',
            'neededSupplies.supply', 'neededSupplies.orderItems', 'expectedHours.printer',
        ]);
        $uses = $project->uses()->with(['supply', 'location.parent.parent', 'batchChanges.purchase.supply.purchases', 'batchChanges.costPurchase.supply.purchases'])->orderBy('id')->get();

        return [
            ...self::project($project),
            'customer_id' => $project->customer_id,
            'notes' => $project->notes,
            'labor_rate' => $project->laborRate(),
            'markup_percent' => $project->markup(),
            'cost' => round($project->cost(), 2),
            'supplies_used' => $uses->map(fn (StockChange $use) => self::projectUse($use))->all(),
            'supplies_needed' => array_values($project->neededSupplies->filter(fn (NeededSupply $needed) => $needed->needed() > 0)
                ->map(fn (NeededSupply $needed) => ['supply_id' => $needed->supply_id, 'supply' => $needed->supply->name, ...self::neededAmounts($needed)])->all()),
            'tools' => $project->tools->map->only(['id', 'name'])->all(),
            'hours' => $project->timeEntries->map(fn (TimeEntry $entry) => self::hours($entry))->all(),
            'expected_hours' => $project->expectedHours->map(fn (ExpectedHours $expected) => [
                'type' => $expected->printer->name ?? 'Labor',
                'expected' => TimeEntry::format($expected->minutes),
                'logged' => TimeEntry::format($expected->logged()),
            ])->all(),
            'other_charges' => $project->charges->map->only(['description', 'amount'])->all(),
            'estimate' => ($project->invoice->lines ?? $project->priceLines())->map(fn ($line) => [
                'description' => $line->description,
                'quantity' => $line->quantity,
                'amount' => (float) $line->amount,
            ])->all(),
            'payments' => $project->payments->map(fn ($payment) => [
                'date' => $payment->paid_on->toDateString(),
                'amount' => $payment->amount,
                'method' => $payment->method?->name,
            ])->all(),
            'invoice' => $project->invoice === null ? null : self::invoice($project->invoice),
        ];
    }

    /** @return array<string, mixed> */
    public static function projectUse(StockChange $use): array
    {
        return [
            'use_id' => $use->id,
            'supply_id' => $use->supply_id,
            'supply' => $use->supply->name,
            'spool_id' => $use->spool_id,
            'quantity' => $use->batchQuantity(),
            'unit' => $use->supply->unit->value,
            'cost' => $use->batchCost() === null ? 'unknown' : round($use->batchCost(), 4),
            'location' => self::place($use->location),
            'note' => $use->reason,
            'date' => $use->created_at->toDateString(),
        ];
    }

    /** @return array<string, mixed> */
    public static function hours(TimeEntry $entry): array
    {
        return [
            'hours_id' => $entry->id,
            'type' => $entry->printer->name ?? 'Labor',
            'time' => TimeEntry::format($entry->minutes),
            'cost' => $entry->cost() ?? 'unknown',
            'date' => $entry->worked_on->toDateString(),
            'note' => $entry->note,
        ];
    }

    /** @return array<string, mixed> */
    public static function invoice(Invoice $invoice): array
    {
        return [
            'number' => $invoice->number,
            'project_id' => $invoice->project_id,
            'project' => $invoice->project->name,
            'customer' => $invoice->project->customer?->name,
            'date' => $invoice->issued_on->toDateString(),
            'due_on' => $invoice->due_on?->toDateString(),
            'status' => $invoice->status()->getLabel(),
            'total' => $invoice->total(),
            'balance_due' => $invoice->balance(),
        ];
    }

    /** @return array<string, float> */
    private static function neededAmounts(NeededSupply $needed): array
    {
        return [
            'needed' => $needed->needed(),
            'set_aside' => $needed->set_aside,
            'on_order' => $needed->onOrder(),
            'to_order' => $needed->to_order,
        ];
    }
}
