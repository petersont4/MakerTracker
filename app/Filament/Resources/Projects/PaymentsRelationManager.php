<?php

namespace App\Filament\Resources\Projects;

use App\Filament\Invoices\PaymentFields;
use App\Models\Payment;
use App\Models\Project;
use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Schema;
use Filament\Support\Enums\Width;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Support\Number;

/**
 * What the customer paid, also before there is an invoice.
 *
 * @method Project getOwnerRecord()
 */
class PaymentsRelationManager extends RelationManager
{
    protected static string $relationship = 'payments';

    public function form(Schema $schema): Schema
    {
        return $schema->columns(1)->components(PaymentFields::make());
    }

    public function table(Table $table): Table
    {
        return $table
            ->modelLabel('payment')
            ->modifyQueryUsing(fn ($query) => $query->with('method'))
            ->defaultSort(fn ($query) => $query->orderByDesc('paid_on')->orderByDesc('id'))
            ->recordAction(null)
            ->columns([
                TextColumn::make('amount')
                    ->state(fn (Payment $record) => Number::currency($record->amount)),
                TextColumn::make('method.name')
                    ->label('Method'),
                TextColumn::make('note')
                    ->wrap()
                    ->searchable(),
                TextColumn::make('paid_on')
                    ->label('Date')
                    ->date()
                    ->sortable(),
            ])
            ->headerActions([
                CreateAction::make()
                    ->label('Add payment')
                    ->modalHeading('Add payment')
                    ->modalSubmitActionLabel('Save')
                    ->modalWidth(Width::Large)
                    ->createAnother(false)
                    ->successNotificationTitle('Payment added'),
            ])
            ->recordActions([
                EditAction::make()
                    ->iconButton()
                    ->icon(Heroicon::OutlinedPencilSquare)
                    ->tooltip('Edit')
                    ->modalHeading('Edit payment')
                    ->modalSubmitActionLabel('Save')
                    ->modalWidth(Width::Large)
                    ->successNotificationTitle('Saved'),
                DeleteAction::make()
                    ->label('Remove')
                    ->iconButton()
                    ->tooltip('Remove')
                    ->modalHeading(fn (Payment $record) => 'Remove '.Number::currency($record->amount))
                    ->modalSubmitActionLabel('Remove')
                    ->successNotificationTitle('Payment removed'),
            ])
            ->emptyStateHeading('No payments yet')
            ->emptyStateDescription(null);
    }
}
