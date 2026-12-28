<?php

namespace App\Filament\Resources\Projects\Pages;

use App\Filament\Resources\Projects\ProjectResource;
use App\Filament\Stock\StockActions;
use App\Models\Project;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Support\Number;
use Livewire\Attributes\On;

/** @method Project getRecord() */
#[On(StockActions::CHANGED)]
class EditProject extends EditRecord
{
    protected static string $resource = ProjectResource::class;

    public function getSubheading(): string
    {
        return 'Cost: '.Number::currency($this->getRecord()->load(Project::COST_RELATIONS)->cost());
    }

    protected function getHeaderActions(): array
    {
        return [
            DeleteAction::make()
                ->disabled(fn (Project $record) => $record->stockChanges()->exists())
                ->tooltip(fn (Project $record) => $record->stockChanges()->exists()
                    ? 'Supplies were used for this project. Remove those first.'
                    : null)
                ->modalDescription('This also deletes its photos. You can\'t undo this.'),
        ];
    }
}
