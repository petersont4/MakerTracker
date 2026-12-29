<?php

namespace App\Filament\Resources\Spools;

use App\Filament\Resources\Spools\Pages\AddSpools;
use App\Filament\Resources\Spools\Pages\ListSpools;
use App\Filament\Resources\Spools\Pages\ViewSpool;
use App\Filament\Spools\SpoolTable;
use App\Filament\Stock\StockHistoryRelationManager;
use App\Models\Spool;
use App\Support\Money;
use BackedEnum;
use Filament\Infolists\Components\ColorEntry;
use Filament\Infolists\Components\ImageEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

/** The menu item and the list are only for filament. Every roll and bottle has a page here too. */
class SpoolResource extends Resource
{
    protected static ?string $model = Spool::class;

    protected static ?string $slug = 'spools';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCircleStack;

    protected static ?int $navigationSort = 3;

    protected static string|UnitEnum|null $navigationGroup = 'Inventory';

    protected static ?string $navigationLabel = 'Filament';

    protected static ?string $breadcrumb = 'Filament';

    protected static bool $isGloballySearchable = false;

    public static function infolist(Schema $schema): Schema
    {
        return $schema->components([
            Section::make()
                ->columns(['default' => 2, 'lg' => 4])
                ->columnSpanFull()
                ->schema([
                    ImageEntry::make('image')
                        ->hiddenLabel()
                        ->state(fn (Spool $record) => $record->supply->imageUrl())
                        ->imageSize(96)
                        ->extraImgAttributes(['class' => 'app-item-image'])
                        ->visible(fn (Spool $record) => $record->supply->image !== null)
                        ->columnSpanFull(),
                    TextEntry::make('left')
                        ->label('Left')
                        ->state(fn (Spool $record) => $record->left() > 0 ? $record->formattedLeft() : 'Empty')
                        ->weight('bold'),
                    TextEntry::make('location')
                        ->state(fn (Spool $record) => $record->location?->fullNameWithPosition())
                        ->placeholder('None'),
                    TextEntry::make('emptySpool')
                        ->label('Empty spool')
                        ->visible(fn (Spool $record) => $record->supply->isFilament())
                        ->state(fn (Spool $record) => $record->emptySpool?->label())
                        ->placeholder('Not weighed yet'),
                    ColorEntry::make('supply.color_hex')
                        ->label('Color')
                        ->visible(fn (Spool $record) => $record->supply->isFilament())
                        ->placeholder('None'),
                    TextEntry::make('cost')
                        ->label(fn (Spool $record) => "Cost per {$record->supply->container()}")
                        ->state(fn (Spool $record) => $record->cost() === null ? null : Money::perUnit($record->cost()))
                        ->placeholder('Unknown'),
                    TextEntry::make('gram_cost')
                        ->label(fn (Spool $record) => "Cost per {$record->supply->unit->singular()}")
                        ->state(fn (Spool $record) => $record->purchase->unitCost() === null ? null : Money::perUnit($record->purchase->unitCost()))
                        ->placeholder('Unknown'),
                    TextEntry::make('purchase.store')
                        ->label('Store')
                        ->placeholder('Unknown'),
                    TextEntry::make('purchase.purchased_on')
                        ->label('Date')
                        ->date()
                        ->placeholder('Unknown'),
                ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        $table = SpoolTable::configure($table, showsFilament: true)
            ->modifyQueryUsing(fn (Builder $query) => $query->whereHas('supply', fn (Builder $query) => $query->whereNotNull('filament_material_id')));

        return $table
            ->searchPlaceholder('Color, material, brand or location')
            ->filters([
                ...$table->getFilters(),
                SelectFilter::make('material')
                    ->relationship('supply.filamentMaterial', 'name')
                    ->searchable()
                    ->preload()
                    ->multiple(),
                SelectFilter::make('brand')
                    ->relationship('supply.filamentBrand', 'name')
                    ->searchable()
                    ->preload()
                    ->multiple(),
            ])
            ->emptyStateHeading('No spools');
    }

    public static function getRelations(): array
    {
        return [
            StockHistoryRelationManager::class,
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListSpools::route('/'),
            'create' => AddSpools::route('/add'),
            'view' => ViewSpool::route('/{record}'),
        ];
    }
}
