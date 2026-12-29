<?php

namespace App\Mcp\Tools;

use App\Models\Project;
use Illuminate\Contracts\JsonSchema\JsonSchema;

class AddProjectTools extends Change
{
    protected string $description = 'Adds tools that were used for a project. They don\'t add to its cost.';

    public function schema(JsonSchema $schema): array
    {
        return [
            'project_id' => $schema->integer()->required(),
            'tool_ids' => $schema->array()->items($schema->integer())->required(),
        ];
    }

    protected function rules(array $input): array
    {
        return [
            'project_id' => ['required', 'integer', 'exists:projects,id'],
            'tool_ids' => ['required', 'array', 'list'],
            'tool_ids.*' => ['integer', 'exists:tools,id'],
        ];
    }

    protected function run(array $data): array
    {
        $project = Project::query()->findOrFail($data['project_id']);
        $this->refuseComplete($project);
        $project->tools()->syncWithoutDetaching($data['tool_ids']);

        return ['project' => $project->name, 'tools' => $project->tools()->orderBy('name')->pluck('name')->all()];
    }
}
