<?php

namespace App\Filament\Spools;

use App\Filament\Items\ItemImageColumn;
use App\Filament\Resources\Spools\SpoolResource;
use App\Models\Spool;
use App\Support\Money;
use Filament\Tables\Columns\ColorColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Enums\RecordActionsPosition;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;

/** What the list of all filament and the tab with the spools, rolls or bottles of one supply share. */
class SpoolTable
{
    /**
     * @param  string  $container  What one is called, such as "spool" or "bottle".
     * @param  bool  $showsFilament  Whether the spools can be of different filaments.
     */
    public static function configure(Table $table, string $container = 'spool', bool $showsFilament = false): Table
    {
        return $table
            ->modelLabel($container)
            ->modifyQueryUsing(fn (Builder $query) => $query
                ->withLeft()
                ->with(['supply.filamentBrand', 'supply.filamentMaterial', 'supply.purchases', 'location.parent.parent', 'purchase.supply.purchases']))
            ->defaultSort('id', 'desc')
            ->recordUrl(fn (Spool $record) => SpoolResource::getUrl('view', ['record' => $record]))
            ->columns([
                ...($showsFilament ? [ItemImageColumn::make(fn (Spool $record) => $record->supply->imageUrl())] : []),
                TextColumn::make('id')
                    ->label(Str::ucfirst($container))
                    ->formatStateUsing(fn (Spool $record) => $record->number())
                    ->sortable(),
                ...($showsFilament ? self::color() : []),
                TextColumn::make('amount_left')
                    ->label('Left')
                    ->state(fn (Spool $record) => $record->left() > 0 ? $record->formattedLeft() : 'Empty')
                    ->description(fn (Spool $record) => 'of '.$record->supply->unit->format($record->purchase->containerSize()))
                    ->sortable(),
                ...($showsFilament ? self::materialAndBrand() : []),
                TextColumn::make('location.name')
                    ->label('Location')
                    ->state(fn (Spool $record) => $record->location?->fullName())
                    ->placeholder('None')
                    ->wrap()
                    ->searchable(),
                TextColumn::make('cost')
                    ->label("Cost per {$container}")
                    ->state(fn (Spool $record) => $record->cost() === null ? null : Money::perUnit($record->cost()))
                    ->placeholder('Unknown')
                    ->visibleFrom('md'),
            ])
            // In front, because the columns can be wider than the screen.
            ->recordActions([
                SpoolActions::logPrint()->iconButton()->tooltip('Log print'),
                SpoolActions::use()->iconButton()->tooltip('Use'),
                SpoolActions::shrink()->iconButton()->tooltip('Shrink'),
                SpoolActions::weigh()->iconButton()->tooltip('Weigh'),
                SpoolActions::count()->iconButton()->tooltip('Count'),
                SpoolActions::move()->iconButton()->tooltip('Move'),
            ], position: RecordActionsPosition::BeforeColumns)
            ->filters([
                Filter::make('hide_empty')
                    ->label('Hide empty '.Str::plural($container))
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
