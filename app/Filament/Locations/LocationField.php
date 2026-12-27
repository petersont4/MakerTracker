<?php

namespace App\Filament\Locations;

use App\Models\Location;
use App\Models\Supply;
use Closure;
use Filament\Forms\Components\Select;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Group;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection as SupportCollection;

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
                ->options(fn () => self::options())
                ->getSearchResultsUsing(null)
                ->getOptionLabelFromRecordUsing(fn (Location $record) => $record->fullNameWithPosition())
                ->searchable()
                ->noOptionsMessage('There are no locations yet. Add them on the Locations page.')
                ->rule(fn (?Model $record) => function (string $attribute, array $value, Closure $fail) use ($record) {
                    if (! $record instanceof Supply) {
                        return;
                    }

                    foreach ($record->locations->whereNotIn('id', $value) as $location) {
                        if ($record->stockAt($location->id) > 0) {
                            $fail("{$location->label()} still has {$record->unit->format($record->stockAt($location->id))}. Move that on the Stock tab first.");
                        }
                    }
                })
                ->live(),
            View::make('filament.location-preview')
                ->visible(fn (Get $get) => self::chosen($get)->isNotEmpty())
                ->viewData(fn (Get $get) => ['locations' => self::chosen($get)]),
        ])->columnSpanFull();
    }

    /** For what has a location for each spool, roll or bottle: where the new ones go. */
    public static function usual(): Component
    {
        return Group::make([
            Select::make('usual_location_id')
                ->label('Location')
                ->placeholder('None')
                ->options(fn () => self::options())
                ->searchable()
                ->noOptionsMessage('There are no locations yet. Add them on the Locations page.')
                ->helperText('New ones go here. After that, each one can be moved on its own.')
                ->live(),
            View::make('filament.location-preview')
                ->visible(fn (Get $get) => $get('usual_location_id') !== null)
                ->viewData(fn (Get $get) => ['locations' => Location::query()->with('parent.parent')->findMany([$get('usual_location_id')])]),
        ])->columnSpanFull();
    }

    /**
     * The full names to choose from, by id.
     *
     * @param  array<int|string>|null  $ids  Only these locations.
     * @return SupportCollection<int, string>
     */
    public static function options(?array $ids = null): SupportCollection
    {
        return Location::query()
            ->with('parent.parent')
            ->when($ids !== null, fn (Builder $query) => $query->whereKey($ids))
            ->get()
            ->toBase()
            ->mapWithKeys(fn (Location $location) => [$location->id => $location->fullNameWithPosition()])
            ->sort(SORT_NATURAL | SORT_FLAG_CASE);
    }

    /** @return Collection<int, Location> */
    private static function chosen(Get $get): Collection
    {
        return Location::query()->with('parent.parent')->findMany($get('locations') ?? []);
    }
}
