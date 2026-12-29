<?php

namespace App\Filament\Resources\Projects\Pages;

use App\Filament\Invoices\InvoiceActions;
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
            InvoiceActions::estimate(),
            InvoiceActions::create(),
            InvoiceActions::open(),
            DeleteAction::make()
                ->disabled(fn (Project $record) => $this->whyKept($record) !== null)
                ->tooltip(fn (Project $record) => $this->whyKept($record))
                ->modalDescription('This also deletes its photos. You can\'t undo this.'),
        ];
    }

    private function whyKept(Project $project): ?string
    {
        return match (true) {
            $project->invoice()->exists() => 'This project has an invoice. Delete that first.',
            $project->stockChanges()->exists() => 'Supplies were used for this project. Remove those first.',
            $project->timeEntries()->exists() => 'Hours were added to this project. Remove those first.',
            $project->payments()->exists() => 'This project has payments. Remove those first.',
            default => null,
        };
    }
}
