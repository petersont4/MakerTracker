<?php

namespace App\Mcp\Lookups;

use App\Mcp\Present;
use App\Models\Supply;
use Illuminate\Contracts\JsonSchema\JsonSchema;

class ShowSupply extends Lookup
{
    protected string $description = 'Shows everything about one supply: stock per location or per spool, roll or bottle, purchases, open orders, and which projects need it.';

    public function schema(JsonSchema $schema): array
    {
        return [
            'id' => $schema->integer()->required(),
        ];
    }

    protected function rules(array $input): array
    {
        return [
            'id' => ['required', 'integer', 'exists:supplies,id'],
        ];
    }

    protected function run(array $data): array
    {
        return Present::supplyDetails(Supply::query()->findOrFail($data['id']));
    }
}
