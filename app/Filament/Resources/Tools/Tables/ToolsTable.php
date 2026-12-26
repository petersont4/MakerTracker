<?php

namespace App\Filament\Resources\Tools\Tables;

use App\Filament\Locations\LocationColumn;
use App\Filament\Purchases\PurchaseColumns;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class ToolsTable
{
    public static function configure(Table $table): Table
    {
        // No Edit button: a row opens the edit page.
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with('locations.parent.parent'))
            ->defaultSort('name')
            ->searchable(['purchases.order_number'])
            ->searchPlaceholder('Name, location, store or order number')
            ->columns([
                TextColumn::make('name')
                    ->wrap()
                    ->searchable()
                    ->sortable(),
                LocationColumn::make(),
                PurchaseColumns::quantity(),
                PurchaseColumns::stores(),
                PurchaseColumns::lastDate(),
                PurchaseColumns::cost(),
            ])
            ->filters([
                PurchaseColumns::storeFilter(),
            ]);
    }
}
