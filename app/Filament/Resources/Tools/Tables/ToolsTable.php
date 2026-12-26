<?php

namespace App\Filament\Resources\Tools\Tables;

use App\Filament\Purchases\PurchaseColumns;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class ToolsTable
{
    public static function configure(Table $table): Table
    {
        // No Edit button: a row opens the edit page.
        return $table
            ->defaultSort('name')
            ->columns([
                TextColumn::make('name')
                    ->searchable()
                    ->sortable(),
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
