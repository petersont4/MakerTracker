<?php

namespace App\Mcp\Lookups;

use App\Mcp\Present;
use App\Models\Project;
use Illuminate\Contracts\JsonSchema\JsonSchema;

class ListProjects extends Lookup
{
    protected string $description = 'Lists projects with their status, customer and ids.';

    public function schema(JsonSchema $schema): array
    {
        return [
            'search' => $schema->string()->description('Words from the name. Leave out for everything.'),
            'only_open' => $schema->boolean()->description('Without the complete ones.'),
            'customer_id' => $schema->integer(),
            'page' => $schema->integer(),
        ];
    }

    protected function rules(array $input): array
    {
        return [
            'search' => ['nullable', 'string'],
            'only_open' => ['nullable', 'boolean'],
            'customer_id' => ['nullable', 'integer', 'exists:customers,id'],
            'page' => ['nullable', 'integer', 'min:1'],
        ];
    }

    protected function run(array $data): array
    {
        $query = Project::query()->with(['customer', 'status'])->orderByDesc('id')
            ->when($data['only_open'] ?? false, fn ($query) => $query->open())
            ->when($data['customer_id'] ?? null, fn ($query, $id) => $query->where('customer_id', $id));
        $this->search($query, $data['search'] ?? null, ['name', 'notes']);

        return $this->page($query, $data['page'] ?? null, Present::project(...));
    }
}
