<?php

namespace App\Mcp\Tools;

use App\Mcp\Present;
use App\Mcp\Refused;
use App\Models\Purchase;
use App\Models\Supply;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Arr;

class SavePurchase extends Change
{
    use BuysThings;

    protected string $description = 'Adds one supply or tool that was bought and is here already, and puts a supply in stock. With an id, it changes that purchase, and the stock along with it. Use save-order for something with shipping or tax, with several items, or that still has to arrive.';

    public function schema(JsonSchema $schema): array
    {
        return [
            'id' => $schema->integer()->description('The purchase_id to change. Leave out to add a new one.'),
            ...$this->quantityFields($schema),
            'store' => $schema->string()->nullable(),
            'order_number' => $schema->string()->nullable(),
            'date' => $schema->string()->nullable()->description('YYYY-MM-DD. Today when it is left out, and null when it isn\'t known.'),
            'location_id' => $schema->integer()->nullable()->description('Only for a new purchase of a supply. Its usual location when it is left out, and null for no location.'),
            'same_order_number_ok' => $schema->boolean(),
        ];
    }

    protected function rules(array $input): array
    {
        return [
            'id' => ['integer', 'exists:purchases,id'],
            ...$this->quantityRules(! isset($input['id'])),
            'store' => ['nullable', 'string', 'max:255'],
            'order_number' => ['nullable', 'string', 'max:255'],
            'date' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:today'],
            'location_id' => ['nullable', 'integer', 'exists:locations,id'],
            'same_order_number_ok' => ['boolean'],
        ];
    }

    protected function run(array $data): array
    {
        $purchase = isset($data['id']) ? Purchase::query()->findOrFail($data['id']) : null;
        $details = Arr::only($data, ['store', 'order_number']) + (array_key_exists('date', $data) ? ['purchased_on' => $data['date']] : []);

        if ($purchase !== null) {
            return $this->change($purchase, $data, $details);
        }

        $item = $this->boughtItem($data);

        if (! ($data['same_order_number_ok'] ?? false)) {
            $this->refuseSameOrder($data['order_number'] ?? null, item: $item);
        }

        if (array_key_exists('location_id', $data) && ! $item instanceof Supply) {
            throw new Refused('Give the location of a tool with save-tool.');
        }

        $purchase = $item->purchases()->create([...$this->boughtColumns($item, $data), 'purchased_on' => today(), ...$details]);

        if (array_key_exists('location_id', $data)) {
            $item->placePurchase($purchase, $data['location_id']);
        }

        return $this->present($purchase);
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  array<string, mixed>  $details
     * @return array<string, mixed>
     */
    private function change(Purchase $purchase, array $data, array $details): array
    {
        if ($purchase->order_item_id !== null) {
            throw new Refused("This came from an order. Change it there, with save-order-item or save-order. The order is {$purchase->orderItem->order_id}.");
        }

        if (isset($data['supply_id']) || isset($data['tool_id']) || array_key_exists('location_id', $data)) {
            throw new Refused('A purchase can\'t change to another item or location. Move the stock with move-stock.');
        }

        $purchase->update([...$this->boughtColumns($purchase->supply ?? $purchase->tool, $data, $purchase), ...$details]);

        return $this->present($purchase);
    }

    /** @return array<string, mixed> */
    private function present(Purchase $purchase): array
    {
        $item = $purchase->refresh()->supply ?? $purchase->tool;

        return [
            'saved' => Present::purchase($purchase, $item),
            ...$item instanceof Supply
                ? ['spool_ids' => $purchase->spools()->orderBy('id')->pluck('id')->all(), 'supply' => Present::supply($item->fresh())]
                : ['tool' => Present::tool($item)],
        ];
    }
}
