<?php

namespace App\Mcp\Tools;

use App\Mcp\Present;
use App\Mcp\Refused;
use App\Models\Order;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Arr;

class SaveOrder extends Change
{
    use AddsOrderItems, BuysThings;

    protected string $description = 'Adds an order with its items, or changes the details of the one with this id. Fields that are left out stay as they are. Everything is on order until receive-order. Add missing supplies and tools first with save-supply and save-tool.';

    public function schema(JsonSchema $schema): array
    {
        return [
            'id' => $schema->integer()->description('Leave out to add a new one.'),
            'store' => $schema->string(),
            'order_number' => $schema->string()->nullable(),
            'date' => $schema->string()->description('YYYY-MM-DD. Today when it is left out.'),
            'expected_on' => $schema->string()->nullable()->description('YYYY-MM-DD.'),
            'shipping' => $schema->number()->nullable()->description('In dollars, for the whole order.'),
            'tax' => $schema->number()->nullable()->description('In dollars, for the whole order.'),
            'tracking' => $schema->string()->nullable()->description('A number or link.'),
            'notes' => $schema->string()->nullable(),
            'items' => $schema->array()->items($schema->object([
                ...$this->quantityFields($schema),
                'project_ids' => $this->projectField($schema),
            ]))->description('Only for a new order. Use save-order-item for one that exists.'),
            'same_order_number_ok' => $schema->boolean(),
        ];
    }

    protected function rules(array $input): array
    {
        $isNew = ! isset($input['id']);

        return [
            'id' => ['integer', 'exists:orders,id'],
            'store' => [$isNew ? 'required' : 'filled', 'string', 'max:255'],
            'order_number' => ['nullable', 'string', 'max:255'],
            'date' => ['filled', 'date_format:Y-m-d', 'before_or_equal:today'],
            'expected_on' => ['nullable', 'date_format:Y-m-d'],
            'shipping' => self::MONEY,
            'tax' => self::MONEY,
            'tracking' => ['nullable', 'string', 'max:2048'],
            'notes' => ['nullable', 'string', 'max:5000'],
            'items' => [$isNew ? 'required' : 'prohibited', 'array', 'list'],
            ...collect([...$this->quantityRules(true), ...$this->projectRules()])->mapWithKeys(fn (array $rules, string $field) => ["items.*.{$field}" => $rules])->all(),
            'same_order_number_ok' => ['boolean'],
        ];
    }

    protected function run(array $data): array
    {
        $order = Order::query()->findOrNew($data['id'] ?? null);

        if (isset($data['order_number']) && $data['order_number'] !== $order->order_number && ! ($data['same_order_number_ok'] ?? false)) {
            $this->refuseSameOrder($data['order_number'], $order->id);
        }

        $order->fill(Arr::only($data, ['store', 'order_number', 'expected_on', 'tracking', 'notes']));
        $order->ordered_on = $data['date'] ?? $order->ordered_on ?? today();

        foreach (['shipping', 'tax'] as $extra) {
            if (array_key_exists($extra, $data)) {
                $order->{$extra} = $data[$extra];
            }
        }

        $order->save();

        foreach ($data['items'] ?? [] as $number => $item) {
            try {
                $this->addItem($order, $item);
            } catch (Refused $exception) {
                throw new Refused('Item '.($number + 1).': '.$exception->getMessage());
            }
        }

        return Present::orderDetails($order);
    }
}
