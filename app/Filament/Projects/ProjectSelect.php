<?php

namespace App\Filament\Projects;

use App\Filament\Resources\Projects\Schemas\ProjectForm;
use App\Models\Project;
use App\Models\ProjectStatus;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Schemas\Schema;
use Illuminate\Database\Eloquent\Builder;

/** The project that something is used for. Complete ones aren't in the list, because nothing is added to those. */
class ProjectSelect
{
    public static function make(): Select
    {
        return Select::make('project_id')
            ->label('Project')
            ->options(fn () => Project::query()
                ->whereHas('status', fn (Builder $query) => $query->where('is_complete', false))
                ->orderBy('name')
                ->pluck('name', 'id'))
            ->searchable()
            ->noOptionsMessage('Use the + button to add a project.')
            ->noSearchResultsMessage('No open project has this name. Use the + button to add one.')
            ->createOptionForm(fn (Schema $schema) => $schema
                ->model(Project::class)
                ->components([ProjectForm::name(), ProjectForm::customer()]))
            ->createOptionUsing(fn (array $data) => Project::query()->create([
                ...$data,
                'project_status_id' => ProjectStatus::forNewProjects()?->id,
            ])->id)
            ->createOptionModalHeading('New project')
            ->createOptionAction(fn (Action $action) => $action->label('New project'));
    }
}
