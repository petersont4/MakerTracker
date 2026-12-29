<?php

namespace App\Mcp\Tools;

use App\Mcp\Present;
use App\Models\Project;
use Illuminate\Contracts\JsonSchema\JsonSchema;

class SetExpectedHours extends Change
{
    use TakesTime;

    protected string $description = 'Saves how long a project will take in total, for its estimate. That is with the hours that were logged already.';

    public function schema(JsonSchema $schema): array
    {
        return [
            'project_id' => $schema->integer()->required(),
            'printer_id' => $schema->integer()->description('The tool_id of a printer. Leave out for labor.'),
            'hours' => $schema->integer()->description('Whole hours. The rest goes in minutes.'),
            'minutes' => $schema->integer()->description('0 to 59.'),
        ];
    }

    protected function rules(array $input): array
    {
        return [
            'project_id' => ['required', 'integer', 'exists:projects,id'],
            'printer_id' => ['integer', 'exists:tools,id'],
            ...$this->timeRules(true),
        ];
    }

    protected function run(array $data): array
    {
        $project = Project::query()->findOrFail($data['project_id']);
        $this->refuseComplete($project);
        $project->expectedHours()->updateOrCreate(['tool_id' => $this->printer($data['printer_id'] ?? null)?->id], ['minutes' => $this->minutes($data)]);

        return ['expected_hours' => Present::projectDetails($project)['expected_hours']];
    }
}
