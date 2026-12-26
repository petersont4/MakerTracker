<?php

namespace App\Filament\Purchases;

use App\Enums\Unit;
use App\Filament\Locations\LocationField;
use App\Filament\Stock\StockActions;
use App\Models\Purchase;
use App\Models\Supply;
use App\Support\Money;
use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Support\Number;
use Illuminate\Support\Str;

/** The list of purchases on the page of a tool or a supply. */
class PurchasesRelationManager extends RelationManager
{
    protected static string $relationship = 'purchases';

    public function form(Schema $schema): Schema
    {
        return $schema
            ->columns(2)
            ->components([
                ...PurchaseFields::make(
                    fn () => $this->unit(),
                    fn () => $this->package(),
                    fn () => $this->getOwnerRecord()->purchases()->latest('id')->value('package_size'),
                ),
                Select::make('location_id')
                    ->label('Location')
                    ->placeholder('None')
                    ->options(fn () => LocationField::options())
                    ->default(fn () => $this->getOwnerRecord()->onlyLocationId())
                    ->searchable()
                    // After that, stock is moved on the Stock tab.
                    ->visible(fn (string $operation) => $operation === 'create' && $this->getOwnerRecord() instanceof Supply),
            ]);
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
                    ->placeholder('Unknown')
                    ->sortable(),
                TextColumn::make('store')
                    ->placeholder('Unknown')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('order_number')
                    ->placeholder('None')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('quantity')
                    ->formatStateUsing(fn (Purchase $record) => $this->describeQuantity($record))
                    ->sortable(),
                TextColumn::make('package_cost')
                    ->label(fn () => 'Cost per '.($this->package() ?? $this->unit()->singular()))
                    ->formatStateUsing(fn (float $state) => Money::perUnit($state))
                    ->placeholder('Unknown')
                    ->sortable(),
                TextColumn::make('unit_cost')
                    ->label(fn () => 'Cost per '.$this->unit()->singular())
                    ->state(fn (Purchase $record) => $record->unitCost() === null ? null : Money::perUnit($record->unitCost()))
                    ->placeholder('Unknown')
                    // Without packages, it is the same as the column before it.
                    ->visible(fn () => $this->package() !== null),
            ])
            ->headerActions([
                CreateAction::make()
                    ->label('Add purchase')
                    ->modalHeading('Add purchase')
                    ->after(function (Purchase $record, array $data) {
                        $record->supply?->placePurchase($record, $data['location_id'] ?? null);
                        $this->dispatch(StockActions::CHANGED);
                    }),
            ])
            ->recordActions([
                // Only the icons, so that the columns fit.
                EditAction::make()
                    ->iconButton()
                    ->using(fn (EditAction $action, Purchase $record, array $data) => StockActions::attempt($action, fn () => $record->update($data)))
                    ->after(fn () => $this->dispatch(StockActions::CHANGED)),
                DeleteAction::make()
                    ->iconButton()
                    ->using(fn (DeleteAction $action, Purchase $record) => StockActions::attempt($action, fn () => $record->delete()))
                    ->after(fn () => $this->dispatch(StockActions::CHANGED)),
            ])
            ->emptyStateHeading('No purchases yet');
    }

    private function unit(): Unit
    {
        return $this->getOwnerRecord()->purchaseUnit();
    }

    private function package(): ?string
    {
        return $this->getOwnerRecord()->purchasePackage();
    }

    /** Such as "2 spools of 1,000 g", or "12.5 ft" for something bought loose. */
    private function describeQuantity(Purchase $purchase): string
    {
        $size = $this->unit()->format($purchase->package_size);

        return match (true) {
            $this->package() !== null => Number::format($purchase->packages, maxPrecision: 3).' '.Str::plural($this->package(), $purchase->packages).' of '.$size,
            $purchase->package_size != 1 => Number::format($purchase->packages, maxPrecision: 3).' x '.$size,
            default => $this->unit()->format($purchase->quantity),
        };
    }
}
