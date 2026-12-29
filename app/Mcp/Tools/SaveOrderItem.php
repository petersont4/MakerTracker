<?php

namespace App\Mcp\Tools;

use App\Mcp\Present;
use App\Mcp\Refused;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Supply;
use Illuminate\Contracts\JsonSchema\JsonSchema;

class SaveOrderItem extends Change
{
    use AddsOrderItems, BuysThings;

    protected string $description = 'Adds an item to an order that exists, or changes the item with this id. Fields that are left out stay as they are.';

    public function schema(JsonSchema $schema): array
    {
        return [
            'id' => $schema->integer()->description('The order_item_id to change. Leave out to add a new one.'),
            'order_id' => $schema->integer()->description('For a new item.'),
            ...$this->quantityFields($schema),
            'project_ids' => $this->projectField($schema),
        ];
    }

    protected function rules(array $input): array
    {
        $isNew = ! isset($input['id']);

        return [
            'id' => ['integer', 'exists:order_items,id'],
            'order_id' => [$isNew ? 'required' : 'prohibited', 'integer', 'exists:orders,id'],
            ...$this->quantityRules($isNew),
            ...$this->projectRules(),
        ];
    }

    protected function run(array $data): array
    {
        if (! isset($data['id'])) {
            $order = Order::query()->findOrFail($data['order_id']);
            $this->addItem($order, $data);

            return Present::orderDetails($order);
        }

        $orderItem = OrderItem::query()->findOrFail($data['id']);
        $this->change($orderItem, $data);

        return Present::orderDetails($orderItem->order);
    }

    /** @param  array<string, mixed>  $data */
    private function change(OrderItem $orderItem, array $data): void
    {
        $old = $orderItem->item() ?? throw new Refused('This item was deleted.');
        $item = isset($data['supply_id']) || isset($data['tool_id']) ? $this->boughtItem($data) : $old;
        $isOther = ! $item->is($old);

        if ($orderItem->isHandled() && ($isOther || (isset($data['package_size']) && $data['package_size'] != $orderItem->package_size))) {
            throw new Refused('Some of it was received or canceled already, so only the quantity and cost can change.');
        }

        $handled = round($orderItem->receivedPackages() + $orderItem->canceled_packages, 3);

        if (isset($data['quantity']) && $data['quantity'] < $handled) {
            throw new Refused("{$orderItem->describe($handled)} was received or canceled already.");
        }

        $neededIds = $isOther || isset($data['project_ids'])
            ? $this->neededIds($item, $data['project_ids'] ?? null)
            : $orderItem->neededSupplies->modelKeys();

        if ($isOther) {
            // What it was ordered for goes back on the order lists of the old supply.
            $orderItem->orderFor([]);
            $orderItem->supply_id = $item instanceof Supply ? $item->id : null;
            $orderItem->tool_id = $item instanceof Supply ? null : $item->id;
        }

        $orderItem->update($this->boughtColumns($item, ['quantity' => $orderItem->packages, ...$data], $isOther ? null : $orderItem));
        $orderItem->unsetRelations()->orderFor($neededIds);
    }
}
