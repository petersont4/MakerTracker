<?php

namespace App\Filament\Resources\Projects\Pages;

use App\Filament\Resources\Projects\ProjectResource;
use App\Filament\Stock\StockActions;
use App\Models\Project;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Support\Number;
use Illuminate\Support\Str;
use Livewire\Attributes\On;

/** @method Project getRecord() */
#[On(StockActions::CHANGED)]
class EditProject extends EditRecord
{
    protected static string $resource = ProjectResource::class;

    public function getSubheading(): string
    {
        $project = $this->getRecord()->load(Project::COST_RELATIONS);
        $cost = ($project->isComplete() ? 'Cost: ' : 'Cost so far: ').Number::currency($project->cost());
        $unknown = $project->suppliesWithoutCost();

        return $unknown === 0
            ? $cost
            : "{$cost}, without {$unknown} ".Str::plural('supply', $unknown).' with an unknown cost';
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
