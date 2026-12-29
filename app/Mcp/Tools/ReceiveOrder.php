<?php

namespace App\Mcp\Tools;

use App\Mcp\Present;
use App\Mcp\Refused;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Purchase;
use App\Models\Supply;
use Illuminate\Contracts\JsonSchema\JsonSchema;

class ReceiveOrder extends Change
{
    protected string $description = 'Receives what arrived from an order, and puts it in stock. Without items, everything that is still on order goes to its usual location.';

    public function schema(JsonSchema $schema): array
    {
        return [
            'order_id' => $schema->integer()->required(),
            'items' => $schema->array()->items($schema->object([
                'order_item_id' => $schema->integer()->required(),
                'quantity' => $schema->number()->description('How many packages, or pieces and so on. Everything that is still on order when it is left out.'),
                'location_id' => $schema->integer()->nullable()->description('Its usual location when it is left out, and null for no location.'),
            ]))->description('Only what arrived. The same item can be in it more than once, to divide it over locations.'),
        ];
    }

    protected function rules(array $input): array
    {
        return [
            'order_id' => ['required', 'integer', 'exists:orders,id'],
            'items' => ['filled', 'array', 'list'],
            'items.*.order_item_id' => ['required', 'integer'],
            'items.*.quantity' => ['filled', ...self::QUANTITY],
            'items.*.location_id' => ['nullable', 'integer', 'exists:locations,id'],
        ];
    }

    protected function run(array $data): array
    {
        $order = Order::query()->with(['items.purchases', 'items.supply', 'items.tool'])->findOrFail($data['order_id']);
        $items = $data['items'] ?? $order->items->filter(fn (OrderItem $item) => $item->packagesOnOrder() > 0)
            ->map(fn (OrderItem $item) => ['order_item_id' => $item->id])->values()->all();

        if ($items === []) {
            throw new Refused('Nothing is on order anymore.');
        }

        $received = $order->receive(array_map(fn (array $row) => $this->row($order, $row), $items));

        return [
            'spool_ids' => $received->flatMap(fn (Purchase $purchase) => $purchase->spools()->orderBy('id')->pluck('id'))->all(),
            'order' => Present::orderDetails($order),
        ];
    }

    /**
     * @param  array<string, mixed>  $row
     * @return array{order_item_id: int, packages: float, location_id: ?int}
     */
    private function row(Order $order, array $row): array
    {
        $orderItem = $order->items->find($row['order_item_id']) ?? throw new Refused("There is no item {$row['order_item_id']} on this order.");
        $item = $orderItem->item() ?? throw new Refused("Item {$orderItem->id} was deleted.");
        $quantity = (float) ($row['quantity'] ?? $orderItem->packagesOnOrder());
        $orderItem->refuseMoreThanOnOrder(max($quantity, 0.001));

        if (($item->purchasePackage() !== null || $item->purchaseUnit()->isWhole()) && $quantity != (int) $quantity) {
            throw new Refused("The quantity of {$item->name} has to be a whole number.");
        }

        $locationId = array_key_exists('location_id', $row) ? $row['location_id'] : $item->usualLocationId();

        if ($locationId === null && ! array_key_exists('location_id', $row) && $item instanceof Supply) {
            throw new Refused("Give a location_id for {$item->name}, or null for no location. ".($item->locations->isEmpty()
                ? 'It has no location yet.'
                : "It is in: {$item->locationNames()->implode(', ')}."));
        }

        return ['order_item_id' => $orderItem->id, 'packages' => $quantity, 'location_id' => $locationId];
    }
}
