<?php

namespace App\Mcp\Lookups;

use App\Mcp\Present;
use App\Models\Supply;
use Illuminate\Contracts\JsonSchema\JsonSchema;

class ListSupplies extends Lookup
{
    protected string $description = 'Lists supplies, filament included, with their stock, locations and ids.';

    public function schema(JsonSchema $schema): array
    {
        return [
            'search' => $schema->string()->description('Words from the name. Leave out for everything.'),
            'category' => $schema->string(),
            'location_id' => $schema->integer()->description('Only what is in this location itself.'),
            'only_low' => $schema->boolean()->description('Only what is below its minimum stock.'),
            'only_on_order' => $schema->boolean(),
            'page' => $schema->integer(),
        ];
    }

    protected function rules(array $input): array
    {
        return [
            'search' => ['nullable', 'string'],
            'category' => ['nullable', 'string', 'exists:supply_categories,name'],
            'location_id' => ['nullable', 'integer', 'exists:locations,id'],
            'only_low' => ['nullable', 'boolean'],
            'only_on_order' => ['nullable', 'boolean'],
            'page' => ['nullable', 'integer', 'min:1'],
        ];
    }

    protected function run(array $data): array
    {
        $query = Supply::query()->with(Present::SUPPLY_RELATIONS)->orderBy('name')
            ->when($data['category'] ?? null, fn ($query, $name) => $query->whereRelation('category', 'name', $name))
            ->when($data['location_id'] ?? null, fn ($query, $id) => $query->whereRelation('locations', 'locations.id', $id))
            ->when($data['only_low'] ?? false, fn ($query) => $query->low())
            ->when($data['only_on_order'] ?? false, fn ($query) => $query->whereHas('openOrderItems'));
        $this->search($query, $data['search'] ?? null, ['name', 'notes']);

        return $this->page($query, $data['page'] ?? null, Present::supply(...));
    }
}
