<?php

namespace App\Mcp\Tools;

use App\Mcp\Present;
use App\Mcp\Refused;
use App\Models\OrderItem;
use Illuminate\Contracts\JsonSchema\JsonSchema;

class CancelOrderItem extends Change
{
    protected string $description = 'Cancels an item on an order that never arrives, or arrived broken. It doesn\'t go in stock.';

    public function schema(JsonSchema $schema): array
    {
        return [
            'order_item_id' => $schema->integer()->required(),
            'quantity' => $schema->number()->description('Everything that is still on order when it is left out.'),
            'note' => $schema->string()->nullable()->description('Such as "Refunded".'),
            'still_needed' => $schema->boolean()->description('Whether it goes back on the order lists of the projects it was for. Ask the user when it was for a project.'),
        ];
    }

    protected function rules(array $input): array
    {
        return [
            'order_item_id' => ['required', 'integer', 'exists:order_items,id'],
            'quantity' => ['filled', ...self::QUANTITY],
            'note' => ['nullable', 'string', 'max:255'],
            'still_needed' => ['boolean'],
        ];
    }

    protected function run(array $data): array
    {
        $item = OrderItem::query()->findOrFail($data['order_item_id']);

        if ($item->neededOnOrder() > 0 && ! isset($data['still_needed'])) {
            throw new Refused('It was ordered for '.$item->neededSupplies->pluck('project.name')->join(', ', ' and ').'. Ask whether it is still needed, and give still_needed.');
        }

        $quantity = (float) ($data['quantity'] ?? $item->packagesOnOrder());

        if (($item->item()?->purchasePackage() !== null || $item->item()?->purchaseUnit()->isWhole()) && $quantity != (int) $quantity) {
            throw new Refused("The quantity of {$item->name()} has to be a whole number.");
        }

        $item->refuseMoreThanOnOrder(max($quantity, 0.001));
        $item->cancel($quantity, $data['note'] ?? $item->cancel_note, $data['still_needed'] ?? true);

        return Present::orderDetails($item->order);
    }
}
