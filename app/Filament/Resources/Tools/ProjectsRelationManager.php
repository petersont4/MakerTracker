<?php

namespace App\Filament\Resources\Tools;

use App\Filament\Resources\Projects\ProjectResource;
use App\Filament\Resources\Projects\Tables\ProjectsTable;
use App\Models\Project;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Table;

/** The projects that a tool was used for. They are added on the page of the project. */
class ProjectsRelationManager extends RelationManager
{
    protected static string $relationship = 'projects';

    public function table(Table $table): Table
    {
        return $table
            ->defaultSort(ProjectsTable::byStatus(...))
            ->columns([
                ProjectsTable::name(),
                ProjectsTable::status(),
                ProjectsTable::created(),
            ])
            ->recordUrl(fn (Project $record) => ProjectResource::getUrl('edit', ['record' => $record]))
            ->emptyStateHeading('No projects yet')
            ->emptyStateDescription('Add this tool on the page of a project.');
    }
}
