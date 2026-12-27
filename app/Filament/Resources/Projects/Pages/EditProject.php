<?php

namespace App\Filament\Resources\Projects\Pages;

use App\Filament\Resources\Projects\ProjectResource;
use App\Models\Project;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;

class EditProject extends EditRecord
{
    protected static string $resource = ProjectResource::class;

    protected function getHeaderActions(): array
    {
        return [
            DeleteAction::make()
                ->disabled(fn (Project $record) => $record->stockChanges()->exists())
                ->tooltip(fn (Project $record) => $record->stockChanges()->exists()
                    ? 'Supplies were used for this project. Undo that in their stock history first.'
                    : null)
                ->modalDescription('This also deletes its photos. You can\'t undo this.'),
        ];
    }
}
