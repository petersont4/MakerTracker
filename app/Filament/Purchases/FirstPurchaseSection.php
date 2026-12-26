<?php

namespace App\Filament\Purchases;

use App\Enums\Unit;
use Closure;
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
     */
    public static function make(Closure $unit, Closure $package): Section
    {
        return Section::make('First purchase')
            ->description('You can add more purchases after saving.')
            ->visibleOn('create')
            ->columnSpanFull()
            ->schema([
                Toggle::make('has_purchase')
                    ->label('Add a purchase now')
                    ->default(true)
                    ->live(),
                Group::make()
                    ->statePath('purchase')
                    ->columns(2)
                    ->visible(fn (Get $get) => (bool) $get('has_purchase'))
                    ->schema(fn (Get $get) => PurchaseFields::make(fn () => $unit($get), fn () => $package($get))),
            ]);
    }
}
