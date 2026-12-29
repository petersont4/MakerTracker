<?php

namespace App\Filament\Purchases;

use App\Enums\Unit;
use App\Filament\NumberField;
use App\Filament\ReusableTextSelect;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Purchase;
use App\Models\PurchaseLink;
use Closure;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Field;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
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
            ...self::quantityAndCost($unit, $package, $usualSize),
            self::store(),
            DatePicker::make('purchased_on')
                ->label('Date')
                ->default(fn () => today())
                ->maxDate(fn () => today()),
            TextInput::make('order_number')
                ->trim()
                ->maxLength(255),
        ];
    }

    /** One of the stores that were used before, or a new one. */
    public static function store(): Select
    {
        return ReusableTextSelect::make('store', self::usedStores(...), 'store')
            ->label('Store');
    }

    /** @return Collection<int, string> */
    public static function usedStores(): Collection
    {
        return Purchase::query()->whereNotNull('store')->distinct()->pluck('store')
            ->merge(Order::query()->distinct()->pluck('store'))
            ->merge(PurchaseLink::query()->whereNotNull('store')->distinct()->pluck('store'));
    }

    /**
     * How much of something, and what it costs. An order has these for each item.
     *
     * @param  Closure(): Unit  $unit
     * @param  Closure(): ?string  $package
     * @param  Closure(): ?float  $usualSize
     * @return array<Field>
     */
    public static function quantityAndCost(Closure $unit, Closure $package, ?Closure $usualSize = null): array
    {
        return [
            NumberField::make('packages', decimals: fn () => $package() === null && ! $unit()->isWhole() ? 3 : 0)
                ->label(fn () => $package() === null ? 'Quantity' : 'Quantity ('.Str::plural($package()).')')
                ->suffix(fn () => $package() === null ? $unit()->symbol() : null)
                ->rule('gt:0')
                ->rule(fn (?Model $record) => function (string $attribute, mixed $value, Closure $fail) use ($record) {
                    $handled = $record instanceof OrderItem ? round($record->receivedPackages() + $record->canceled_packages, 3) : 0;

                    if ($value < $handled) {
                        $fail("{$record->describe($handled)} was received or canceled already.");
                    }
                })
                ->required(),
            NumberField::make('package_cost', decimals: fn () => 4)
                ->label(fn () => match (true) {
                    $package() !== null => 'Cost per '.$package(),
                    $unit()->isWhole() => 'Cost each',
                    default => 'Cost per '.$unit()->singular(),
                })
                ->helperText('Leave blank if you don\'t know.')
                ->prefix('$')
                ->minValue(0),
            NumberField::make('package_size', decimals: fn () => $unit()->isWhole() ? 0 : 3)
                ->label(fn () => $unit()->measure().' per '.($package() ?? 'package'))
                ->suffix(fn () => $unit()->symbol())
                ->default($usualSize)
                ->disabled(fn (?Model $record) => $record instanceof OrderItem && $record->isHandled())
                ->rule('gt:0')
                ->required()
                // Also shown when an older purchase came in packages and the supply no longer does.
                ->visible(fn (?Model $record) => $package() !== null || (($record instanceof Purchase || $record instanceof OrderItem) && $record->package_size != 1))
                ->columnSpanFull(),
        ];
    }
}
