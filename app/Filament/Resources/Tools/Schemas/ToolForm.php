<?php

namespace App\Filament\Resources\Tools\Schemas;

use App\Enums\Unit;
use App\Filament\Locations\LocationField;
use App\Filament\Purchases\FirstPurchaseSection;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Section;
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
                        Textarea::make('notes')
                            ->autosize()
                            ->maxLength(5000),
                    ]),
                FirstPurchaseSection::make(fn () => Unit::Pieces, fn () => null),
            ]);
    }
}
