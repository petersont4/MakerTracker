<?php

namespace App\Filament\Invoices;

use App\Exceptions\CannotInvoice;
use App\Filament\Resources\Invoices\InvoiceResource;
use App\Filament\Resources\Projects\ProjectResource;
use App\Models\Invoice;
use App\Models\Project;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Notifications\Notification;
use Filament\Support\Enums\Width;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Number;

/** The buttons on the pages of a project that lead to its estimate and invoice. */
class InvoiceActions
{
    public static function estimate(): Action
    {
        return Action::make('estimate')
            ->icon(Heroicon::OutlinedCalculator)
            ->color('gray')
            ->url(fn (Project $record) => ProjectResource::getUrl('estimate', ['record' => $record]))
            ->hidden(fn (Project $record) => $record->invoice()->exists());
    }

    /** Only works for a complete project. Before that, it says what has to happen first. */
    public static function create(): Action
    {
        return Action::make('createInvoice')
            ->label('Create invoice')
            ->icon(Heroicon::OutlinedDocumentText)
            ->hidden(fn (Project $record) => $record->invoice()->exists())
            ->disabled(fn (Project $record) => $record->whyNoInvoice() !== null)
            ->tooltip(fn (Project $record) => $record->whyNoInvoice())
            ->modalDescription(function (Project $record) {
                $lines = $record->priceLines();
                $unknown = $lines->where('isUnknown', true)->pluck('description');

                return 'Total: '.Number::currency($lines->sum('amount')).'.'
                    .($unknown->isEmpty() ? '' : ' Unknown cost: '.$unknown->implode(', ').'.');
            })
            ->modalSubmitActionLabel('Create')
            ->modalWidth(Width::Large)
            ->schema([
                DatePicker::make('issued_on')
                    ->label('Date')
                    ->default(fn () => today())
                    ->required(),
                DatePicker::make('due_on')
                    ->label('Due date')
                    ->default(fn () => today()->addDays(Invoice::DAYS_TO_PAY))
                    ->afterOrEqual('issued_on')
                    ->validationMessages(['after_or_equal' => 'This can\'t be before the date of the invoice.']),
            ])
            ->action(function (Action $action, Project $record, array $data) {
                try {
                    $invoice = Invoice::createFor($record, $data['issued_on'], $data['due_on']);
                } catch (CannotInvoice $exception) {
                    Notification::make()->danger()->title('Not created')->body($exception->getMessage())->send();
                    $action->halt();
                }

                Notification::make()->success()->title("Invoice {$invoice->number} created")->send();
                $action->redirect(InvoiceResource::getUrl('view', ['record' => $invoice]));
            });
    }

    public static function open(): Action
    {
        return Action::make('invoice')
            ->label(fn (Project $record) => "Invoice {$record->invoice?->number}")
            ->icon(Heroicon::OutlinedDocumentText)
            ->url(fn (Project $record) => $record->invoice === null ? null : InvoiceResource::getUrl('view', ['record' => $record->invoice]))
            ->visible(fn (Project $record) => $record->invoice !== null);
    }
}
