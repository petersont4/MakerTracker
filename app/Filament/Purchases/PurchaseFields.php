<?php

namespace App\Filament\Purchases;

use App\Enums\Unit;
use App\Models\Purchase;
use Closure;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Field;
use Filament\Forms\Components\TextInput;

/** The details of one purchase, which are the same for tools and supplies. */
class PurchaseFields
{
    /**
     * @param  Closure(): Unit  $unit  What the item is counted in. It can change while the form is open.
     * @return array<Field>
     */
    public static function make(Closure $unit): array
    {
        return [
            TextInput::make('quantity')
                ->numeric()
                ->step('any')
                ->suffix(fn () => $unit()->symbol())
                ->rule(fn () => $unit()->isWhole() ? 'integer' : 'decimal:0,3')
                ->rule('gt:0')
                ->maxValue(999_999_999)
                ->validationMessages([
                    'integer' => 'Pieces are whole numbers.',
                    'decimal' => 'Use at most 3 decimals.',
                    'gt' => 'This has to be more than 0.',
                ])
                ->required(),
            TextInput::make('cost')
                ->label('Total cost')
                ->helperText('For the whole quantity. Leave blank if you don\'t know.')
                ->prefix('$')
                ->numeric()
                ->step('any')
                ->rule('decimal:0,2')
                ->validationMessages(['decimal' => 'Use at most 2 decimals.'])
                ->minValue(0)
                ->maxValue(99_999_999),
            TextInput::make('store')
                ->label('Where purchased')
                ->trim()
                ->maxLength(255)
                ->datalist(fn () => Purchase::query()->whereNotNull('store')->distinct()->orderBy('store')->pluck('store')),
            DatePicker::make('purchased_on')
                ->label('Date')
                ->default(fn () => today())
                ->maxDate(fn () => today()),
        ];
    }
}
