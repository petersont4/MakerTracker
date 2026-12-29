<?php

namespace App\Mcp\Lookups;

use App\Mcp\Present;
use App\Models\Location;
use App\Models\Supply;
use App\Models\Tool;
use Illuminate\Contracts\JsonSchema\JsonSchema;

class ShowLocation extends Lookup
{
    protected string $description = 'Shows one location: what is in it, and which locations are inside it.';

    public function schema(JsonSchema $schema): array
    {
        return [
            'id' => $schema->integer()->required(),
        ];
    }

    protected function rules(array $input): array
    {
        return [
            'id' => ['required', 'integer', 'exists:locations,id'],
        ];
    }

    protected function run(array $data): array
    {
        $location = Location::query()->with(['parent.parent', 'children.parent.parent', 'tools', 'supplies.stockPerLocation'])->findOrFail($data['id']);

        return [
            ...Present::location($location),
            'supplies' => $location->supplies->map(fn (Supply $supply) => [
                'id' => $supply->id,
                'name' => $supply->name,
                'quantity_here' => $supply->stockAt($location->id),
                'unit' => $supply->unit->value,
            ])->all(),
            'tools' => $location->tools->map(fn (Tool $tool) => $tool->only(['id', 'name']))->all(),
            'inside' => $location->sortedChildren()->map(Present::location(...))->all(),
        ];
    }
}
