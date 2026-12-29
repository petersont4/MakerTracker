<?php

namespace App\Mcp\Lookups;

use App\Mcp\Present;
use App\Models\Location;
use Illuminate\Contracts\JsonSchema\JsonSchema;

class ListLocations extends Lookup
{
    protected string $description = 'Lists the locations with their full names and ids, such as "Drawer wall > M3 (Row 2, Column 5)". Rows and columns count from the top left, in the holes of the board.';

    public function schema(JsonSchema $schema): array
    {
        return [
            'search' => $schema->string()->description('Words from the full name. Leave out for everything.'),
            'inside_id' => $schema->integer()->description('Only what is directly inside this location.'),
        ];
    }

    protected function rules(array $input): array
    {
        return [
            'search' => ['nullable', 'string'],
            'inside_id' => ['nullable', 'integer', 'exists:locations,id'],
        ];
    }

    protected function run(array $data): array
    {
        $words = preg_split('/\s+/', mb_strtolower($data['search'] ?? ''), flags: PREG_SPLIT_NO_EMPTY) ?: [];

        // The full name isn't in the database, so it is searched here.
        $locations = Location::query()->with('parent.parent')
            ->when($data['inside_id'] ?? null, fn ($query, $id) => $query->where('parent_id', $id))
            ->get()->toBase()
            ->map(Present::location(...))
            ->filter(fn (array $location) => array_all($words, fn (string $word) => str_contains(mb_strtolower($location['name']), $word)))
            ->sortBy('name', SORT_NATURAL | SORT_FLAG_CASE);

        return ['total' => $locations->count(), 'results' => $locations->values()->all()];
    }
}
