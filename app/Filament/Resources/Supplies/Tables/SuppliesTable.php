<?php

namespace App\Filament\Resources\Supplies\Tables;

use App\Filament\Purchases\PurchaseColumns;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

class SuppliesTable
{
    public static function configure(Table $table): Table
    {
        // No Edit button: a row opens the edit page.
        return $table
            ->defaultSort('name')
            ->searchable(['purchases.order_number'])
            ->searchPlaceholder('Name, store or order number')
            ->columns([
                TextColumn::make('name')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('category.name')
                    ->placeholder('None')
                    ->searchable()
                    ->sortable()
                    ->visibleFrom('md'),
                PurchaseColumns::quantity(),
                PurchaseColumns::stores(),
                PurchaseColumns::lastDate(),
                PurchaseColumns::cost(),
            ])
            ->filters([
                SelectFilter::make('category')
                    ->relationship('category', 'name')
                    ->searchable()
                    ->preload()
                    ->multiple(),
                PurchaseColumns::storeFilter(),
            ]);
    }
}
