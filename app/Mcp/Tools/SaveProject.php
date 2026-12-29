<?php

namespace App\Mcp\Tools;

use App\Exceptions\ProjectIsComplete;
use App\Mcp\Present;
use App\Mcp\Refused;
use App\Models\Project;
use App\Models\ProjectStatus;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Arr;

class SaveProject extends Change
{
    protected string $description = 'Adds a project, or changes the one with this id. Fields that are left out stay as they are.';

    public function schema(JsonSchema $schema): array
    {
        return [
            'id' => $schema->integer()->description('Leave out to add a new one.'),
            'name' => $schema->string(),
            'customer_id' => $schema->integer()->nullable()->description('Null when the user makes it for themselves.'),
            'status' => $schema->string()->description('One from list-choices. Nothing can be added to a complete project.'),
            'labor_rate' => $schema->number()->nullable()->description('Dollars per hour. New projects get the usual rate when it is left out.'),
            'markup_percent' => $schema->number()->nullable()->description('Markup on materials. New projects get the usual one when it is left out.'),
            'notes' => $schema->string()->nullable(),
        ];
    }

    protected function rules(array $input): array
    {
        return [
            'id' => ['integer', 'exists:projects,id'],
            'name' => [isset($input['id']) ? 'filled' : 'required', 'string', 'max:255'],
            'customer_id' => ['nullable', 'integer', 'exists:customers,id'],
            'status' => ['filled', 'string'],
            'labor_rate' => self::MONEY,
            'markup_percent' => ['nullable', 'numeric', 'decimal:0,2', 'min:0', 'max:1000'],
            'notes' => ['nullable', 'string', 'max:5000'],
        ];
    }

    protected function run(array $data): array
    {
        $project = Project::query()->findOrNew($data['id'] ?? null);
        $isComplete = $project->exists && $project->isComplete();
        $status = isset($data['status']) ? $this->status($data['status']) : ($project->exists ? $project->status : ProjectStatus::forNewProjects());

        // It would change what the project cost.
        if ($isComplete && (array_key_exists('labor_rate', $data) || array_key_exists('markup_percent', $data))) {
            throw new ProjectIsComplete($project);
        }

        if ($project->invoice !== null && (! $status->is_complete || (array_key_exists('customer_id', $data) && $data['customer_id'] !== $project->customer_id))) {
            throw new Refused("This project has invoice {$project->invoice->number}, so its customer and status can't change. The user has to delete the invoice first.");
        }

        $project->fill(Arr::only($data, ['name', 'customer_id', 'labor_rate', 'notes']));
        $project->project_status_id = $status->id;

        if (array_key_exists('markup_percent', $data)) {
            $project->markup = $data['markup_percent'];
        }

        $project->save();

        return Present::projectDetails($project);
    }

    private function status(string $name): ProjectStatus
    {
        return ProjectStatus::query()->whereRaw('lower(name) = ?', [mb_strtolower($name)])->first()
            ?? throw new Refused("There is no status called {$name}. There is: ".ProjectStatus::query()->orderBy('position')->pluck('name')->implode(', ').'.');
    }
}
