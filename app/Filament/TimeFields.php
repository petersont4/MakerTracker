<?php

namespace App\Filament;

use Closure;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Utilities\Get;

/** Two fields for one amount of time. A slicer shows hours and minutes too, so nobody has to work out decimals. */
class TimeFields
{
    public static function make(): Grid
    {
        return Grid::make(2)->schema([
            NumberField::make('hours', decimals: fn () => 0)
                ->minValue(0)
                ->maxValue(9_999)
                ->requiredWithout('minutes')
                ->validationMessages(['required_without' => 'Enter the time.'])
                ->rule(fn (Get $get) => self::someTime($get)),
            NumberField::make('minutes', decimals: fn () => 0)
                ->minValue(0)
                ->maxValue(59)
                // With hours filled in, the message is there already.
                ->rule(fn (Get $get) => self::someTime($get), fn (Get $get) => blank($get('hours'))),
        ]);
    }

    /** @return array{hours: int, minutes: int} What to fill in for a number of minutes. */
    public static function fill(int $minutes): array
    {
        return ['hours' => intdiv($minutes, 60), 'minutes' => $minutes % 60];
    }

    /** @param  array<string, mixed>  $data  What was filled in. */
    public static function minutes(array $data): int
    {
        return (int) $data['hours'] * 60 + (int) $data['minutes'];
    }

    private static function someTime(Get $get): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail) use ($get) {
            if ((int) $get('hours') === 0 && (int) $get('minutes') === 0) {
                $fail('Enter the time.');
            }
        };
    }
}
