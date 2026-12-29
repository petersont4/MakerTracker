<?php

namespace App\Mcp\Lookups;

use App\Mcp\Present;
use App\Models\Project;
use Illuminate\Contracts\JsonSchema\JsonSchema;

class ShowProject extends Lookup
{
    protected string $description = 'Shows everything about one project: supplies used and needed, tools, hours, cost, estimate, payments and invoice. The customer never sees the markup.';

    public function schema(JsonSchema $schema): array
    {
        return [
            'id' => $schema->integer()->required(),
        ];
    }

    protected function rules(array $input): array
    {
        return [
            'id' => ['required', 'integer', 'exists:projects,id'],
        ];
    }

    protected function run(array $data): array
    {
        return Present::projectDetails(Project::query()->findOrFail($data['id']));
    }
}
