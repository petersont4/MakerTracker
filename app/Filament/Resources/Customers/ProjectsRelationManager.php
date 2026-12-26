<?php

namespace App\Filament\Resources\Customers;

use App\Filament\Resources\Projects\ProjectResource;
use App\Filament\Resources\Projects\Tables\ProjectsTable;
use App\Models\Project;
use Filament\Actions\Action;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Table;

/** The projects on the page of a customer. A row opens the project. */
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
            ->headerActions([
                Action::make('addProject')
                    ->label('Add project')
                    ->url(fn () => ProjectResource::getUrl('create', ['customer' => $this->getOwnerRecord()->getKey()])),
            ])
            ->emptyStateHeading('No projects yet');
    }
}
