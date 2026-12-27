<?php

namespace App\Filament\Spools;

use App\Enums\Unit;
use App\Filament\Resources\Spools\SpoolResource;
use App\Models\Spool;
use App\Support\Money;
use Filament\Tables\Columns\ColorColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Enums\RecordActionsPosition;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/** What the list of all spools and the Spools tab of one filament share. */
class SpoolTable
{
    /** @param  bool  $showsFilament  Whether the spools can be of different filaments. */
    public static function configure(Table $table, bool $showsFilament): Table
    {
        return $table
            ->modelLabel('spool')
            ->modifyQueryUsing(fn (Builder $query) => $query
                ->withLeft()
                ->with(['supply.filamentBrand', 'supply.filamentMaterial', 'supply.purchases', 'location.parent.parent', 'purchase.supply.purchases']))
            ->defaultSort('id', 'desc')
            ->recordUrl(fn (Spool $record) => SpoolResource::getUrl('view', ['record' => $record]))
            ->columns([
                TextColumn::make('id')
                    ->label('Spool')
                    ->formatStateUsing(fn (Spool $record) => $record->number())
                    ->sortable(),
                ...($showsFilament ? self::color() : []),
                TextColumn::make('grams_left')
                    ->label('Left')
                    ->state(fn (Spool $record) => $record->left() > 0 ? $record->formattedLeft() : 'Empty')
                    ->description(fn (Spool $record) => 'of '.Unit::Grams->format($record->purchase->package_size))
                    ->sortable(),
                ...($showsFilament ? self::materialAndBrand() : []),
                TextColumn::make('location.name')
                    ->label('Location')
                    ->state(fn (Spool $record) => $record->location?->fullName())
                    ->placeholder('None')
                    ->wrap()
                    ->searchable(),
                TextColumn::make('cost')
                    ->label('Cost per spool')
                    ->state(fn (Spool $record) => $record->purchase->package_cost === null ? null : Money::perUnit($record->purchase->package_cost))
                    ->placeholder('Unknown')
                    ->visibleFrom('md'),
            ])
            // In front, because the columns can be wider than the screen.
            ->recordActions([
                SpoolActions::logPrint()->iconButton()->tooltip('Log print'),
                SpoolActions::shrink()->iconButton()->tooltip('Shrink'),
                SpoolActions::weigh()->iconButton()->tooltip('Weigh'),
                SpoolActions::move()->iconButton()->tooltip('Move'),
            ], position: RecordActionsPosition::BeforeColumns)
            ->filters([
                Filter::make('hide_empty')
                    ->label('Hide empty spools')
                    ->default()
                    ->query(fn (Builder $query) => $query->notEmpty()),
            ]);
    }

    /** @return array<ColorColumn|TextColumn> */
    private static function color(): array
    {
        return [
            ColorColumn::make('supply.color_hex')
                ->label(''),
            TextColumn::make('supply.color_name')
                ->label('Color')
                ->wrap()
                ->searchable()
                ->sortable(),
        ];
    }

    /** @return array<TextColumn> */
    private static function materialAndBrand(): array
    {
        return [
            TextColumn::make('supply.filamentMaterial.name')
                ->label('Material')
                ->searchable()
                ->sortable(),
            TextColumn::make('supply.filamentBrand.name')
                ->label('Brand')
                ->searchable()
                ->sortable(),
        ];
    }
}
