<?php

namespace App\Mcp\Lookups;

use App\Mcp\Present;
use App\Models\Customer;
use Illuminate\Contracts\JsonSchema\JsonSchema;

class ListCustomers extends Lookup
{
    protected string $description = 'Lists customers with their details and ids.';

    public function schema(JsonSchema $schema): array
    {
        return [
            'search' => $schema->string()->description('Words from the name. Leave out for everything.'),
            'page' => $schema->integer(),
        ];
    }

    protected function rules(array $input): array
    {
        return [
            'search' => ['nullable', 'string'],
            'page' => ['nullable', 'integer', 'min:1'],
        ];
    }

    protected function run(array $data): array
    {
        $query = Customer::query()->orderBy('name');
        $this->search($query, $data['search'] ?? null, ['name', 'email', 'phone', 'address', 'notes']);

        return $this->page($query, $data['page'] ?? null, Present::customer(...));
    }
}
