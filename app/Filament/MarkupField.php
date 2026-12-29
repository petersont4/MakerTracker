<?php

namespace App\Filament;

use Filament\Forms\Components\TextInput;

/** What is added to the cost of materials for the customer. */
class MarkupField
{
    public static function make(): TextInput
    {
        return NumberField::make('markup', decimals: fn () => 2)
            ->label('Materials markup')
            ->suffix('%')
            ->minValue(0)
            ->maxValue(1_000);
    }
}
