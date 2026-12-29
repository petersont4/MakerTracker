<?php

namespace App\Mcp\Lookups;

use App\Mcp\Present;
use App\Models\Tool;
use Illuminate\Contracts\JsonSchema\JsonSchema;

class ShowTool extends Lookup
{
    protected string $description = 'Shows everything about one tool, with its purchases and projects.';

    public function schema(JsonSchema $schema): array
    {
        return [
            'id' => $schema->integer()->required(),
        ];
    }

    protected function rules(array $input): array
    {
        return [
            'id' => ['required', 'integer', 'exists:tools,id'],
        ];
    }

    protected function run(array $data): array
    {
        return Present::toolDetails(Tool::query()->findOrFail($data['id']));
    }
}
