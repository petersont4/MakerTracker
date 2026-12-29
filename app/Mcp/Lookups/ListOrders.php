<?php

namespace App\Mcp\Lookups;

use App\Mcp\Present;
use App\Models\Order;
use Illuminate\Contracts\JsonSchema\JsonSchema;

class ListOrders extends Lookup
{
    protected string $description = 'Lists orders, the newest first. Search by order number or store to see whether a receipt was added already.';

    public function schema(JsonSchema $schema): array
    {
        return [
            'search' => $schema->string()->description('Words from the store, order number, tracking or notes.'),
            'only_open' => $schema->boolean()->description('Only what still has to arrive.'),
            'page' => $schema->integer(),
        ];
    }

    protected function rules(array $input): array
    {
        return [
            'search' => ['nullable', 'string'],
            'only_open' => ['nullable', 'boolean'],
            'page' => ['nullable', 'integer', 'min:1'],
        ];
    }

    protected function run(array $data): array
    {
        $query = Order::query()->with(Present::ORDER_RELATIONS)->orderByDesc('ordered_on')->orderByDesc('id')
            ->when($data['only_open'] ?? false, fn ($query) => $query->open());
        $this->search($query, $data['search'] ?? null, ['store', 'order_number', 'tracking', 'notes']);

        return $this->page($query, $data['page'] ?? null, Present::order(...));
    }
}
