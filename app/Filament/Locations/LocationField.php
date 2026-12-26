<?php

namespace App\Filament\Locations;

use App\Models\Location;
use Filament\Forms\Components\Select;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Group;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\View;

/** Chooses where a tool or supply is kept, and shows that place on the map right away. */
class LocationField
{
    public static function make(): Component
    {
        return Group::make([
            Select::make('location_id')
                ->label('Location')
                ->placeholder('None')
                ->options(fn () => Location::query()
                    ->with('parent.parent')
                    ->get()
                    ->mapWithKeys(fn (Location $location) => [$location->id => $location->fullNameWithPosition()])
                    ->sort(SORT_NATURAL | SORT_FLAG_CASE))
                ->searchable()
                ->noOptionsMessage('There are no locations yet. Add them on the Locations page.')
                ->live(),
            View::make('filament.location-preview')
                ->visible(fn (Get $get) => self::chosen($get) !== null)
                ->viewData(fn (Get $get) => ['location' => self::chosen($get)]),
        ])->columnSpanFull();
    }

    private static function chosen(Get $get): ?Location
    {
        return Location::query()->find($get('location_id'));
    }
}
