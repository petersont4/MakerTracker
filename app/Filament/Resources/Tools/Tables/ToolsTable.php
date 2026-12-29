<?php

namespace App\Filament\Resources\Tools\Tables;

use App\Filament\Items\ItemFields;
use App\Filament\Items\ItemImageColumn;
use App\Filament\Locations\LocationColumn;
use App\Filament\Orders\OnOrder;
use App\Filament\Purchases\PurchaseColumns;
use App\Models\Tool;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Enums\RecordActionsPosition;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class ToolsTable
{
    public static function configure(Table $table): Table
    {
        // No Edit button: a row opens the edit page.
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['locations.parent.parent', 'purchaseLinks', ...OnOrder::RELATIONS]))
            ->defaultSort('name')
            ->searchable(['purchases.order_number'])
            ->searchPlaceholder('Name, location, store or order number')
            ->columns([
                ItemImageColumn::make(fn (Tool $record) => $record->imageUrl()),
                TextColumn::make('name')
                    ->wrap()
                    ->searchable()
                    ->sortable(),
                OnOrder::column(),
                LocationColumn::make(),
                PurchaseColumns::quantity(),
                PurchaseColumns::stores(),
                PurchaseColumns::lastDate(),
                PurchaseColumns::cost(),
            ])
            // In front, because the columns can be wider than the screen.
            ->recordActions([
                ItemFields::openPurchaseLinks(fn (Tool $record) => $record->purchaseLinks),
            ], position: RecordActionsPosition::BeforeColumns)
            ->filters([
                OnOrder::filter(),
                PurchaseColumns::storeFilter(),
            ]);
    }
}
