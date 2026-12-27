<?php

namespace App\Filament\Purchases;

use App\Enums\Unit;
use App\Filament\Locations\LocationField;
use App\Filament\Resources\Orders\OrderResource;
use App\Filament\Stock\StockActions;
use App\Models\Purchase;
use App\Models\Supply;
use App\Support\Money;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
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
                    ->default(fn () => $this->getOwnerRecord()->usualLocationId())
                    ->searchable()
                    // After that, stock is moved on the Stock tab.
                    ->visible(fn (string $operation) => $operation === 'create' && $this->getOwnerRecord() instanceof Supply),
            ]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->modelLabel('purchase')
            ->modifyQueryUsing(fn ($query) => $query->with('orderItem'))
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
                    ->formatStateUsing(fn (Purchase $record) => $this->getOwnerRecord()->describeQuantity($record->packages, $record->package_size))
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
                // The details of something that was ordered come from the order.
                Action::make('order')
                    ->label('Open order')
                    ->tooltip('Open order')
                    ->icon(Heroicon::OutlinedTruck)
                    ->color('gray')
                    ->iconButton()
                    ->visible(fn (Purchase $record) => $record->order_item_id !== null)
                    ->url(fn (Purchase $record) => OrderResource::getUrl('edit', ['record' => $record->orderItem->order_id])),
                EditAction::make()
                    ->iconButton()
                    ->visible(fn (Purchase $record) => $record->order_item_id === null)
                    ->using(fn (EditAction $action, Purchase $record, array $data) => StockActions::attempt($action, fn () => $record->update($data)))
                    ->after(fn () => $this->dispatch(StockActions::CHANGED)),
                DeleteAction::make()
                    ->iconButton()
                    ->modalDescription(fn (Purchase $record) => $record->order_item_id === null ? null : 'It was received from an order, and will be on order again.')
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
}
