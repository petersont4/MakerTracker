<?php

namespace App\Filament\Purchases;

use App\Models\Purchase;
use App\Support\Money;
use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

/** The list of purchases on the page of a tool or a supply. */
class PurchasesRelationManager extends RelationManager
{
    protected static string $relationship = 'purchases';

    public function form(Schema $schema): Schema
    {
        return $schema
            ->columns(2)
            ->components(PurchaseFields::make(fn () => $this->getOwnerRecord()->purchaseUnit()));
    }

    public function table(Table $table): Table
    {
        return $table
            ->modelLabel('purchase')
            // The newest first. Ones without a date come last.
            ->defaultSort(fn ($query) => $query->orderByDesc('purchased_on')->orderByDesc('id'))
            ->columns([
                TextColumn::make('purchased_on')
                    ->label('Date')
                    ->date()
                    ->placeholder('Not known')
                    ->sortable(),
                TextColumn::make('store')
                    ->label('Where purchased')
                    ->placeholder('Not known')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('quantity')
                    ->formatStateUsing(fn (float $state) => $this->getOwnerRecord()->purchaseUnit()->format($state))
                    ->sortable(),
                TextColumn::make('cost')
                    ->label('Total cost')
                    ->money('USD')
                    ->placeholder('Not known')
                    ->sortable(),
                TextColumn::make('unit_cost')
                    ->label(fn () => 'Cost per '.$this->getOwnerRecord()->purchaseUnit()->singular())
                    ->state(fn (Purchase $record) => $record->unitCost() === null ? null : Money::perUnit($record->unitCost()))
                    ->placeholder('Not known'),
            ])
            ->headerActions([
                CreateAction::make()->label('Add purchase')->modalHeading('Add purchase'),
            ])
            ->recordActions([
                EditAction::make(),
                DeleteAction::make()->link(),
            ])
            ->emptyStateHeading('No purchases yet');
    }
}
