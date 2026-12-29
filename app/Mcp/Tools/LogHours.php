<?php

namespace App\Mcp\Tools;

use App\Mcp\Present;
use App\Mcp\Refused;
use App\Models\Project;
use App\Models\TimeEntry;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Arr;

class LogHours extends Change
{
    use TakesTime;

    protected string $description = 'Adds hours of labor or of a printer to a project. With an hours_id, it corrects those hours.';

    public function schema(JsonSchema $schema): array
    {
        return [
            'hours_id' => $schema->integer()->description('From show-project, to correct those. Leave out to add new ones.'),
            'project_id' => $schema->integer(),
            'printer_id' => $schema->integer()->description('The tool_id of a printer. Leave out for labor.'),
            'hours' => $schema->integer()->description('Whole hours. The rest goes in minutes. Give both when correcting.'),
            'minutes' => $schema->integer()->description('0 to 59.'),
            'date' => $schema->string()->description('YYYY-MM-DD. Today when it is left out.'),
            'hourly_rate' => $schema->number()->nullable()->description('Only for a printer. Its own rate when it is left out.'),
            'note' => $schema->string()->nullable(),
        ];
    }

    protected function rules(array $input): array
    {
        $isNew = ! isset($input['hours_id']);

        return [
            'hours_id' => ['integer', 'exists:time_entries,id'],
            'project_id' => [$isNew ? 'required' : 'prohibited', 'integer', 'exists:projects,id'],
            'printer_id' => [...$isNew ? [] : ['prohibited'], 'integer', 'exists:tools,id'],
            ...$this->timeRules($isNew),
            'date' => ['filled', 'date_format:Y-m-d', 'before_or_equal:today'],
            'hourly_rate' => self::MONEY,
            'note' => ['nullable', 'string', 'max:255'],
        ];
    }

    protected function run(array $data): array
    {
        $details = [
            ...Arr::only($data, ['hourly_rate', 'note']),
            ...isset($data['date']) ? ['worked_on' => $data['date']] : [],
            ...isset($data['hours']) || isset($data['minutes']) ? ['minutes' => $this->minutes($data)] : [],
        ];
        $entry = isset($data['hours_id']) ? TimeEntry::query()->findOrFail($data['hours_id']) : null;
        $printer = $this->printer($data['printer_id'] ?? null);

        if (isset($data['hourly_rate']) && $printer === null && $entry?->tool_id === null) {
            throw new Refused('Labor has the labor_rate of the project. Change that with save-project.');
        }

        if ($entry === null) {
            $entry = Project::query()->findOrFail($data['project_id'])->timeEntries()->create([
                'tool_id' => $printer?->id,
                // Kept here, so that a new rate of the printer is only for new prints.
                'hourly_rate' => $printer?->hourly_rate,
                'worked_on' => today(),
                ...$details,
            ]);
        } else {
            $entry->update($details);
        }

        $project = $entry->project->fresh(Project::COST_RELATIONS);

        return ['saved' => Present::hours($entry->fresh()), 'project' => $project->name, 'project_cost' => round($project->cost(), 2)];
    }
}
