<?php

namespace App\Filament\Resources\Invoices\Pages;

use App\Filament\Invoices\PaymentFields;
use App\Filament\Resources\Invoices\InvoiceResource;
use App\Filament\Resources\Projects\ProjectResource;
use App\Models\Invoice;
use App\Support\Pdf;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\Concerns\InteractsWithRecord;
use Filament\Resources\Pages\Page;
use Filament\Support\Enums\Width;
use Filament\Support\Icons\Heroicon;

/** @method Invoice getRecord() */
class ViewInvoice extends Page
{
    use InteractsWithRecord;

    protected static string $resource = InvoiceResource::class;

    protected static ?string $breadcrumb = 'View';

    protected string $view = 'filament.pages.document';

    public function mount(int|string $record): void
    {
        $this->record = $this->resolveRecord($record);
    }

    public function getTitle(): string
    {
        return "Invoice {$this->getRecord()->number}";
    }

    /** @return array<string, mixed> */
    protected function getViewData(): array
    {
        $invoice = $this->getRecord();

        return [
            'details' => [
                'Project' => ['text' => $invoice->project->name, 'url' => ProjectResource::getUrl('edit', ['record' => $invoice->project])],
                'Customer' => $invoice->project->customer->name,
                'Date' => $invoice->issued_on->format('M j, Y'),
                'Due date' => $invoice->due_on?->format('M j, Y') ?? 'None',
                'Status' => $invoice->status()->getLabel(),
            ],
            'invoice' => $invoice,
            'lines' => $invoice->lines,
        ];
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('pdf')
                ->label('Save as PDF')
                ->icon(Heroicon::OutlinedArrowDownTray)
                ->color('gray')
                ->action(fn () => Pdf::invoice($this->getRecord())),
            Action::make('addPayment')
                ->label('Add payment')
                ->icon(Heroicon::OutlinedBanknotes)
                ->modalSubmitActionLabel('Save')
                ->modalWidth(Width::Large)
                ->schema(PaymentFields::make())
                ->action(function (array $data) {
                    $this->getRecord()->project->payments()->create($data);
                    $this->getRecord()->project->unsetRelation('payments');
                    Notification::make()->success()->title('Payment added')->send();
                }),
            // The address is worked out now, because the invoice is gone once it is needed.
            DeleteAction::make()
                ->modalHeading(fn (Invoice $record) => "Delete invoice {$record->number}")
                ->modalDescription('Payments stay on the project. You can\'t undo this.')
                ->successRedirectUrl(ProjectResource::getUrl('edit', ['record' => $this->getRecord()->project_id])),
        ];
    }
}
