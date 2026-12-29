<?php

namespace App\Mcp\Tools;

use App\Filament\Orders\OrderItemFields;
use App\Mcp\Refused;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Purchase;
use App\Models\Supply;
use App\Models\Tool;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;

/** What purchases and the items of an order share: a tool or a supply, how much of it, and what it costs. */
trait BuysThings
{
    /** @return array<string, Type> */
    private function quantityFields(JsonSchema $schema): array
    {
        return [
            'supply_id' => $schema->integer()->description('Give this or tool_id.'),
            'tool_id' => $schema->integer(),
            'quantity' => $schema->number()->description('How many packages, when it has a package type. Otherwise how many pieces, feet and so on.'),
            'package_size' => $schema->number()->description('Only with a package type: how much is in one, in the unit of the supply. The same as the last time when it is left out.'),
            'cost' => $schema->number()->nullable()->description('In dollars, of one package, or of one piece, foot and so on. Up to 4 decimals, without shipping and tax. Null when it isn\'t known.'),
        ];
    }

    /** @return array<string, mixed> */
    private function quantityRules(bool $isNew): array
    {
        return [
            'supply_id' => ['integer', 'exists:supplies,id'],
            'tool_id' => ['integer', 'exists:tools,id'],
            'quantity' => [$isNew ? 'required' : 'filled', ...self::QUANTITY],
            'package_size' => ['filled', ...self::QUANTITY],
            'cost' => self::COST,
        ];
    }

    /** @param  array<string, mixed>  $data */
    private function boughtItem(array $data): Tool|Supply
    {
        if (isset($data['supply_id']) === isset($data['tool_id'])) {
            throw new Refused('Give either a supply_id or a tool_id.');
        }

        return isset($data['supply_id'])
            ? Supply::query()->with('packageType')->findOrFail($data['supply_id'])
            : Tool::query()->findOrFail($data['tool_id']);
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  Purchase|OrderItem|null  $record  The one that is changed.
     * @return array<string, mixed> The columns of a purchase or an order item.
     */
    private function boughtColumns(Tool|Supply $item, array $data, Purchase|OrderItem|null $record = null): array
    {
        $columns = [];
        $isPackaged = $item->purchasePackage() !== null || ($record !== null && $record->package_size != 1);

        if (isset($data['quantity'])) {
            if (($isPackaged || $item->purchaseUnit()->isWhole()) && $data['quantity'] != (int) $data['quantity']) {
                throw new Refused("The quantity of {$item->name} has to be a whole number.");
            }

            $columns['packages'] = $data['quantity'];
        }

        if (isset($data['package_size'])) {
            if (! $isPackaged && $data['package_size'] != 1) {
                throw new Refused("{$item->name} has no package type. Give the total quantity without a package_size, and the cost of one.");
            }

            if ($item->purchaseUnit()->isWhole() && $data['package_size'] != (int) $data['package_size']) {
                throw new Refused("The package_size of {$item->name} has to be a whole number.");
            }

            $columns['package_size'] = $data['package_size'];
        } elseif ($record === null) {
            $columns['package_size'] = $isPackaged
                ? OrderItemFields::usualSize($item) ?? throw new Refused("Give the package_size: how much is in one {$item->purchasePackage()} of {$item->name}.")
                : 1;
        }

        if (array_key_exists('cost', $data)) {
            $columns['package_cost'] = $data['cost'];
        }

        return $columns;
    }

    /** So that a receipt isn't added twice. Shops can write a number with or without a #. */
    private function refuseSameOrder(?string $number, ?int $exceptOrderId = null, Tool|Supply|null $item = null): void
    {
        if ($number === null) {
            return;
        }

        $number = ltrim(mb_strtolower($number), '# ');
        $numbers = [$number, "#{$number}", "# {$number}"];
        $isSame = fn ($query) => $query->whereIn($query->raw('lower(order_number)'), $numbers);

        $order = Order::query()->where($isSame)->whereKeyNot($exceptOrderId)->first();

        if ($order !== null) {
            throw new Refused("There is already an order with this number: {$order->name()}, with id {$order->id}. If it really is another order, ask the user, and give same_order_number_ok.");
        }

        // One receipt can have several items, so for a purchase only the same item counts.
        $purchase = Purchase::query()->whereNull('order_item_id')->where($isSame)
            ->when($item, fn ($query) => $query->where($item instanceof Supply ? 'supply_id' : 'tool_id', $item->id))
            ->with(['supply', 'tool'])
            ->first();

        if ($purchase !== null) {
            $name = ($purchase->supply ?? $purchase->tool)?->name;

            throw new Refused("There is already a purchase of {$name} with this order number. If it really is another one, ask the user, and give same_order_number_ok.");
        }
    }
}
