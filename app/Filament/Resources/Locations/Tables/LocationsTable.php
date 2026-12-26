<?php

namespace App\Filament\Resources\Locations\Tables;

use App\Enums\LocationType;
use App\Models\Location;
use Filament\Tables\Columns\ImageColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class LocationsTable
{
    public static function configure(Table $table): Table
    {
        // A row opens the page of the place.
        return $table
            ->modifyQueryUsing(fn (Builder $query, HasTable $livewire) => self::query($query, $livewire))
            ->defaultSort('name')
            ->searchPlaceholder('Search all locations')
            ->columns([
                TextColumn::make('name')
                    ->label('Name')
                    ->state(fn (Location $record) => $record->label())
                    ->description(fn (Location $record) => $record->parent ? 'In '.$record->parent->fullName() : null)
                    ->searchable()
                    ->sortable(),
                TextColumn::make('type')
                    ->badge()
                    ->color('gray')
                    ->sortable(),
                TextColumn::make('position')
                    ->state(fn (Location $record) => $record->name === null ? null : $record->position())
                    ->visibleFrom('md'),
                TextColumn::make('children_count')
                    ->label('Locations inside')
                    ->counts('children')
                    ->visibleFrom('md'),
                ImageColumn::make('photo')
                    ->disk(Location::PHOTO_DISK)
                    ->visibility('private')
                    ->visibleFrom('md'),
            ])
            ->filters([
                SelectFilter::make('type')
                    ->options(LocationType::class),
            ])
            ->emptyStateHeading('No locations')
            ->emptyStateDescription('Add a wall board, shelving or a filament row to start.');
    }

    /** Starts with the boards, shelving and filament rows. A search or a filter looks through what is inside them too. */
    private static function query(Builder $query, HasTable $livewire): Builder
    {
        $isLooking = filled($livewire->getTableSearch()) || filled($livewire->getTableFilterState('type')['value'] ?? null);

        return $query
            ->with('parent.parent')
            ->unless($isLooking, fn (Builder $query) => $query->whereNull('parent_id'));
    }
}
