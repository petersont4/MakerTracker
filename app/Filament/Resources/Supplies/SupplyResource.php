<?php

namespace App\Filament\Resources\Supplies;

use App\Filament\Items\AttachmentsRelationManager;
use App\Filament\Purchases\PurchasesRelationManager;
use App\Filament\Resources\Supplies\Pages\CreateSupply;
use App\Filament\Resources\Supplies\Pages\EditSupply;
use App\Filament\Resources\Supplies\Pages\ListSupplies;
use App\Filament\Resources\Supplies\Schemas\SupplyForm;
use App\Filament\Resources\Supplies\Tables\SuppliesTable;
use App\Filament\Spools\SpoolsRelationManager;
use App\Filament\Stock\StockHistoryRelationManager;
use App\Filament\Stock\StockRelationManager;
use App\Models\Supply;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use UnitEnum;

class SupplyResource extends Resource
{
    protected static ?string $model = Supply::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCube;

    protected static ?int $navigationSort = 2;

    protected static string|UnitEnum|null $navigationGroup = 'Inventory';

    protected static ?string $recordTitleAttribute = 'name';

    /** The search at the top of every page finds everything from one order, tools and supplies together. */
    public static function getGloballySearchableAttributes(): array
    {
        return ['name', 'purchases.order_number'];
    }

    public static function getGlobalSearchEloquentQuery(): Builder
    {
        return parent::getGlobalSearchEloquentQuery()->with(['locations.parent.parent', 'stockPerLocation']);
    }

    /** @param  Supply  $record */
    public static function getGlobalSearchResultDetails(Model $record): array
    {
        return [
            'In stock' => $record->unit->format($record->totalStock()),
            'Locations' => $record->locationNames()->implode(', ') ?: 'None',
        ];
    }

    public static function form(Schema $schema): Schema
    {
        return SupplyForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return SuppliesTable::configure($table);
    }

    public static function getRelations(): array
    {
        return [
            StockRelationManager::class,
            SpoolsRelationManager::class,
            PurchasesRelationManager::class,
            AttachmentsRelationManager::class,
            StockHistoryRelationManager::class,
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListSupplies::route('/'),
            'create' => CreateSupply::route('/create'),
            'edit' => EditSupply::route('/{record}/edit'),
        ];
    }
}
