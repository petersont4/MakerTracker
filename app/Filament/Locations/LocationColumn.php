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
            ->state(fn (Tool|Supply $record) => $record->locations->map->fullName()->sort(SORT_NATURAL | SORT_FLAG_CASE)->values()->all())
            ->listWithLineBreaks()
            ->bulleted(fn (Tool|Supply $record) => $record->locations->count() > 1)
            ->limitList(3)
            ->extraCellAttributes(['style' => 'min-width: 13rem'])
            ->placeholder('None')
            ->wrap()
            ->searchable()
            ->visibleFrom('sm');
    }
}
