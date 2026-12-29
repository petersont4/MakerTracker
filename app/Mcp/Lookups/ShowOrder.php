<?php

namespace App\Mcp\Lookups;

use App\Mcp\Present;
use App\Models\Order;
use Illuminate\Contracts\JsonSchema\JsonSchema;

class ShowOrder extends Lookup
{
    protected string $description = 'Shows one order with its items, what arrived and what each item cost.';

    public function schema(JsonSchema $schema): array
    {
        return [
            'id' => $schema->integer()->required(),
        ];
    }

    protected function rules(array $input): array
    {
        return [
            'id' => ['required', 'integer', 'exists:orders,id'],
        ];
    }

    protected function run(array $data): array
    {
        return Present::orderDetails(Order::query()->findOrFail($data['id']));
    }
}
