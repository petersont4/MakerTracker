<?php

namespace App\Filament\Resources\Supplies\Tables;

use App\Filament\Items\ItemFields;
use App\Filament\Items\ItemImageColumn;
use App\Filament\Locations\LocationColumn;
use App\Filament\Orders\OnOrder;
use App\Filament\Purchases\PurchaseColumns;
use App\Filament\Stock\StockActions;
use App\Models\Supply;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Enums\RecordActionsPosition;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class SuppliesTable
{
    public static function configure(Table $table): Table
    {
        // No Edit button: a row opens the edit page.
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['locations.parent.parent', 'purchaseLinks', 'stockPerLocation', ...OnOrder::RELATIONS])->withSum('stockChanges', 'quantity'))
            ->defaultSort('name')
            ->searchable(['purchases.order_number'])
            ->searchPlaceholder('Name, location, store or order number')
            ->columns([
                ItemImageColumn::make(fn (Supply $record) => $record->imageUrl()),
                TextColumn::make('name')
                    ->wrap()
                    ->searchable()
                    ->sortable(),
                TextColumn::make('category.name')
                    ->placeholder('None')
                    ->searchable()
                    ->sortable()
                    ->visibleFrom('md'),
                TextColumn::make('stock_changes_sum_quantity')
                    ->label('In stock')
                    ->state(fn (Supply $record) => $record->unit->format($record->totalStock()))
                    ->description(fn (Supply $record) => $record->isLow() ? "Low, minimum {$record->unit->format($record->minimum_stock)}" : null)
                    ->color(fn (Supply $record) => $record->isLow() ? 'danger' : null)
                    ->sortable(),
                OnOrder::column(),
                LocationColumn::make(),
                PurchaseColumns::quantity()->toggleable(isToggledHiddenByDefault: true),
                PurchaseColumns::stores(),
                PurchaseColumns::lastDate(),
                PurchaseColumns::cost(),
            ])
            // In front, because the columns can be wider than the screen.
            ->recordActions([
                StockActions::count()->iconButton()->tooltip('Count')
                    // Each spool, roll or bottle is counted on the page of the supply.
                    ->hidden(fn (Supply $record) => $record->hasSpools()),
                ItemFields::openPurchaseLinks(fn (Supply $record) => $record->purchaseLinks),
            ], position: RecordActionsPosition::BeforeColumns)
            ->filters([
                Filter::make('low')
                    ->label('Low stock')
                    ->query(fn (Builder $query) => $query->low()),
                SelectFilter::make('category')
                    ->relationship('category', 'name')
                    ->searchable()
                    ->preload()
                    ->multiple(),
                OnOrder::filter(),
                PurchaseColumns::storeFilter(),
            ]);
    }
}
