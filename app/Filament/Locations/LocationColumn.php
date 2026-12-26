<?php

namespace App\Filament\Locations;

use App\Models\Supply;
use App\Models\Tool;
use Filament\Tables\Columns\TextColumn;

/** Where something is kept, in the lists of tools and supplies. */
class LocationColumn
{
    public static function make(): TextColumn
    {
        return TextColumn::make('locations.name')
            ->label('Locations')
            ->state(fn (Tool|Supply $record) => self::names($record))
            ->listWithLineBreaks()
            ->bulleted(fn (Tool|Supply $record) => count(self::names($record)) > 1)
            ->limitList(3)
            ->extraCellAttributes(['style' => 'min-width: 13rem'])
            ->placeholder('None')
            ->wrap()
            ->searchable()
            ->visibleFrom('sm');
    }

    /**
     * With how much is in each one, when a supply is in several.
     *
     * @return list<string>
     */
    private static function names(Tool|Supply $record): array
    {
        if ($record instanceof Supply && count($record->stockList()) > 1) {
            return array_map(
                fn (array $stock) => ($stock['location']?->fullName() ?? 'No location').': '.$record->unit->format($stock['quantity']),
                $record->stockList(),
            );
        }

        return $record->locations->map->fullName()->sort(SORT_NATURAL | SORT_FLAG_CASE)->values()->all();
    }
}
