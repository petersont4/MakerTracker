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
        return TextColumn::make('location.name')
            ->label('Location')
            ->state(fn (Tool|Supply $record) => $record->location?->label())
            ->description(fn (Tool|Supply $record) => $record->location?->parent?->fullName())
            ->extraCellAttributes(['style' => 'min-width: 11rem'])
            ->placeholder('None')
            ->wrap()
            ->searchable()
            ->visibleFrom('sm');
    }
}
