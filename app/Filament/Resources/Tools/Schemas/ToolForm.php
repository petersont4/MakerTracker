<?php

namespace App\Filament\Resources\Tools\Schemas;

use App\Enums\Unit;
use App\Filament\Items\ItemFields;
use App\Filament\Locations\LocationField;
use App\Filament\Purchases\FirstPurchaseSection;
use App\Filament\RateField;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;

class ToolForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make()
                    ->columnSpanFull()
                    ->schema([
                        TextInput::make('name')
                            ->required()
                            ->trim()
                            ->maxLength(255),
                        LocationField::make(),
                        Toggle::make('is_printer')
                            ->label('Printer')
                            ->live(),
                        RateField::make('hourly_rate')
                            ->visible(fn (Get $get) => $get('is_printer')),
                        ItemFields::image(),
                        ItemFields::purchaseLinks(),
                        Textarea::make('notes')
                            ->autosize()
                            ->maxLength(5000),
                    ]),
                FirstPurchaseSection::make(fn () => Unit::Pieces, fn () => null),
            ]);
    }
}
