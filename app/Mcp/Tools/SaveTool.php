<?php

namespace App\Mcp\Tools;

use App\Mcp\Present;
use App\Models\Tool;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Arr;

class SaveTool extends Change
{
    protected string $description = 'Adds a tool, or changes the one with this id. Fields that are left out stay as they are. A tool is used and kept. What gets used up is a supply. Save what it cost with save-purchase.';

    public function schema(JsonSchema $schema): array
    {
        return [
            'id' => $schema->integer()->description('Leave out to add a new one.'),
            'name' => $schema->string(),
            'location_ids' => $schema->array()->items($schema->integer())->description('All of its locations. This replaces the ones it has.'),
            'is_printer' => $schema->boolean(),
            'hourly_rate' => $schema->number()->nullable()->description('What an hour of a printer costs, in dollars.'),
            'notes' => $schema->string()->nullable(),
        ];
    }

    protected function rules(array $input): array
    {
        return [
            'id' => ['integer', 'exists:tools,id'],
            'name' => [isset($input['id']) ? 'filled' : 'required', 'string', 'max:255'],
            'location_ids' => ['array', 'list'],
            'location_ids.*' => ['integer', 'exists:locations,id'],
            'is_printer' => ['boolean'],
            'hourly_rate' => self::MONEY,
            'notes' => ['nullable', 'string', 'max:5000'],
        ];
    }

    protected function run(array $data): array
    {
        $tool = Tool::query()->findOrNew($data['id'] ?? null);
        $tool->fill(Arr::except($data, ['id', 'location_ids']))->save();

        if (isset($data['location_ids'])) {
            $tool->locations()->sync($data['location_ids']);
        }

        return Present::toolDetails($tool);
    }
}
