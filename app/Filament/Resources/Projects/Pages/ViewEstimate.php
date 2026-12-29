<?php

namespace App\Filament\Resources\Projects\Pages;

use App\Filament\Invoices\InvoiceActions;
use App\Filament\Resources\Projects\ProjectResource;
use App\Models\Project;
use App\Support\Pdf;
use Filament\Actions\Action;
use Filament\Resources\Pages\Concerns\InteractsWithRecord;
use Filament\Resources\Pages\Page;
use Filament\Support\Icons\Heroicon;

/**
 * What a project will probably cost its customer. It is worked out each time, so it is never saved.
 *
 * @method Project getRecord()
 */
class ViewEstimate extends Page
{
    use InteractsWithRecord;

    protected static string $resource = ProjectResource::class;

    protected static ?string $title = 'Estimate';

    protected string $view = 'filament.pages.document';

    public function mount(int|string $record): void
    {
        $this->record = $this->resolveRecord($record);
    }

    /** @return array<string, mixed> */
    protected function getViewData(): array
    {
        $project = $this->getRecord();

        return [
            'details' => [
                'Project' => ['text' => $project->name, 'url' => ProjectResource::getUrl('edit', ['record' => $project])],
                'Customer' => $project->customer->name ?? Project::NO_CUSTOMER,
                'Materials markup' => (float) $project->markup().'%',
            ],
            'invoice' => null,
            'lines' => $project->priceLines(),
        ];
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('pdf')
                ->label('Save as PDF')
                ->icon(Heroicon::OutlinedArrowDownTray)
                ->color('gray')
                ->disabled(fn () => $this->getRecord()->priceLines()->isEmpty())
                ->action(fn () => Pdf::estimate($this->getRecord())),
            InvoiceActions::create()->record(fn () => $this->getRecord()),
        ];
    }
}
