<?php

namespace App\Filament;

use Closure;
use Filament\Forms\Components\TextInput;

/** A field for an amount or a cost, with a limit on its decimals. */
class NumberField
{
    /** @param  Closure(): int  $decimals  How many are allowed. */
    public static function make(string $name, Closure $decimals): TextInput
    {
        return TextInput::make($name)
            ->numeric()
            ->step('any')
            ->rule(fn () => $decimals() === 0 ? 'integer' : 'decimal:0,'.$decimals())
            ->maxValue(9_999_999)
            ->validationMessages([
                'integer' => 'This has to be a whole number.',
                'decimal' => fn () => 'Use at most '.$decimals().' decimals.',
                'gt' => 'This has to be more than 0.',
            ]);
    }
}
