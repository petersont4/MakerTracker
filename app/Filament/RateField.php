<?php

namespace App\Filament;

use Filament\Forms\Components\TextInput;

/** What an hour of labor or of a printer costs. */
class RateField
{
    public static function make(string $name): TextInput
    {
        return NumberField::make($name, decimals: fn () => 2)
            ->label('Rate')
            ->prefix('$')
            ->suffix('per hour')
            ->minValue(0);
    }
}
