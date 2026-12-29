<?php

namespace App\Mcp\Lookups;

use App\Mcp\Present;
use App\Models\Tool;
use Illuminate\Contracts\JsonSchema\JsonSchema;

class ListTools extends Lookup
{
    protected string $description = 'Lists tools, printers included, with their locations and ids.';

    public function schema(JsonSchema $schema): array
    {
        return [
            'search' => $schema->string()->description('Words from the name. Leave out for everything.'),
            'location_id' => $schema->integer()->description('Only what is in this location itself.'),
            'only_printers' => $schema->boolean(),
            'page' => $schema->integer(),
        ];
    }

    protected function rules(array $input): array
    {
        return [
            'search' => ['nullable', 'string'],
            'location_id' => ['nullable', 'integer', 'exists:locations,id'],
            'only_printers' => ['nullable', 'boolean'],
            'page' => ['nullable', 'integer', 'min:1'],
        ];
    }

    protected function run(array $data): array
    {
        $query = Tool::query()->with('locations.parent.parent')->orderBy('name')
            ->when($data['location_id'] ?? null, fn ($query, $id) => $query->whereRelation('locations', 'locations.id', $id))
            ->when($data['only_printers'] ?? false, fn ($query) => $query->where('is_printer', true));
        $this->search($query, $data['search'] ?? null, ['name', 'notes']);

        return $this->page($query, $data['page'] ?? null, Present::tool(...));
    }
}
