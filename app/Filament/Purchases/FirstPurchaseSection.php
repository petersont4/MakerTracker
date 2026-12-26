<?php

namespace App\Filament\Purchases;

use App\Enums\Unit;
use App\Filament\Locations\LocationField;
use Closure;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Group;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;

/**
 * Lets the page that adds a tool or supply record its first purchase too.
 * The page needs the CreatesFirstPurchase trait to save it.
 */
class FirstPurchaseSection
{
    /**
     * @param  Closure(Get): Unit  $unit
     * @param  Closure(Get): ?string  $package
     * @param  bool  $goesInStock  Whether it goes to one of the locations that were chosen for the item.
     */
    public static function make(Closure $unit, Closure $package, bool $goesInStock = false): Section
    {
        return Section::make('First purchase')
            ->description('You can add more purchases after saving.')
            ->visibleOn('create')
            ->columnSpanFull()
            ->schema([
                Toggle::make('has_purchase')
                    ->label('Add purchase')
                    ->default(true)
                    ->live(),
                Group::make()
                    ->statePath('purchase')
                    ->columns(2)
                    ->visible(fn (Get $get) => (bool) $get('has_purchase'))
                    ->schema(fn (Get $get) => [
                        ...PurchaseFields::make(fn () => $unit($get), fn () => $package($get)),
                        Select::make('location_id')
                            ->label('Location')
                            ->placeholder('None')
                            ->options(fn () => LocationField::options($unit($get)->isWhole() ? $get('locations') ?? [] : null))
                            ->searchable()
                            // With one location, it goes there. Rolls and bottles each have their own, so those always get a choice.
                            ->visible(fn () => $goesInStock && (! $unit($get)->isWhole() || count($get('locations') ?? []) > 1)),
                    ]),
            ]);
    }
}
