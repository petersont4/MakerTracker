<?php

namespace App\Filament\Purchases;

use App\Enums\Unit;
use App\Filament\ReusableTextSelect;
use App\Models\Purchase;
use App\Support\Money;
use Closure;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Field;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Utilities\Get;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/** The details of one purchase, which are the same for tools and supplies. */
class PurchaseFields
{
    /**
     * Both can change while the form is open.
     *
     * @param  Closure(): Unit  $unit  What the item is counted in.
     * @param  Closure(): ?string  $package  What it is bought in, such as "spool", or null.
     * @param  Closure(): ?float  $usualSize  How much one package held the last time.
     * @return array<Field>
     */
    public static function make(Closure $unit, Closure $package, ?Closure $usualSize = null): array
    {
        return [
            self::number('packages', decimals: fn () => $package() === null && ! $unit()->isWhole() ? 3 : 0)
                ->label(fn () => $package() === null ? 'Quantity' : 'How many '.Str::plural($package()))
                ->suffix(fn () => $package() === null ? $unit()->symbol() : null)
                ->rule('gt:0')
                ->required(),
            self::number('package_cost', decimals: fn () => 4)
                ->label(fn () => match (true) {
                    $package() !== null => 'Cost per '.$package(),
                    $unit()->isWhole() => 'Cost each',
                    default => 'Cost per '.$unit()->singular(),
                })
                ->helperText('Leave blank if you don\'t know.')
                ->prefix('$')
                ->minValue(0)
                ->live(onBlur: true),
            self::number('package_size', decimals: fn () => $unit()->isWhole() ? 0 : 3)
                ->label(fn () => 'Each '.($package() ?? 'one').' holds')
                ->suffix(fn () => $unit()->symbol())
                ->helperText(fn (Get $get) => self::costPerUnit($get('package_cost'), $get('package_size'), $unit()))
                ->default($usualSize)
                ->rule('gt:0')
                ->required()
                ->live(onBlur: true)
                // Also shown when an older purchase came in packages and the supply no longer does.
                ->visible(fn (?Model $record) => $package() !== null || ($record instanceof Purchase && $record->package_size != 1))
                ->columnSpanFull(),
            ReusableTextSelect::make('store', fn () => Purchase::query()->whereNotNull('store')->distinct()->pluck('store'), 'store')
                ->label('Where purchased'),
            DatePicker::make('purchased_on')
                ->label('Date')
                ->default(fn () => today())
                ->maxDate(fn () => today()),
            TextInput::make('order_number')
                ->trim()
                ->maxLength(255),
        ];
    }

    /** @param  Closure(): int  $decimals  How many are allowed. */
    private static function number(string $name, Closure $decimals): TextInput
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

    private static function costPerUnit(mixed $cost, mixed $size, Unit $unit): ?string
    {
        if (! is_numeric($cost) || ! is_numeric($size) || $size <= 0) {
            return null;
        }

        return 'That is '.Money::perUnit($cost / $size).' per '.$unit->singular().'.';
    }
}
