<?php

namespace App\Filament\Locations;

use App\Models\Location;
use Filament\Forms\Components\Select;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Group;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\View;
use Illuminate\Database\Eloquent\Collection;

/** Chooses where a tool or supply is stored, and shows those locations on the map right away. */
class LocationField
{
    public static function make(): Component
    {
        return Group::make([
            Select::make('locations')
                ->relationship('locations', 'name')
                ->multiple()
                ->placeholder('None')
                // The full names are worked out here, so the browser searches those and not only the last part.
                ->options(fn () => Location::query()
                    ->with('parent.parent')
                    ->get()
                    ->mapWithKeys(fn (Location $location) => [$location->id => $location->fullNameWithPosition()])
                    ->sort(SORT_NATURAL | SORT_FLAG_CASE))
                ->getSearchResultsUsing(null)
                ->getOptionLabelFromRecordUsing(fn (Location $record) => $record->fullNameWithPosition())
                ->searchable()
                ->noOptionsMessage('There are no locations yet. Add them on the Locations page.')
                ->live(),
            View::make('filament.location-preview')
                ->visible(fn (Get $get) => self::chosen($get)->isNotEmpty())
                ->viewData(fn (Get $get) => ['locations' => self::chosen($get)]),
        ])->columnSpanFull();
    }

    /** @return Collection<int, Location> */
    private static function chosen(Get $get): Collection
    {
        return Location::query()->with('parent.parent')->findMany($get('locations') ?? []);
    }
}
