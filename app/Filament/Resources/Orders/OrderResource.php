<?php

namespace App\Filament\Resources\Orders;

use App\Filament\Resources\Orders\Pages\CreateOrder;
use App\Filament\Resources\Orders\Pages\EditOrder;
use App\Filament\Resources\Orders\Pages\ListOrders;
use App\Filament\Resources\Orders\Schemas\OrderForm;
use App\Filament\Resources\Orders\Tables\OrdersTable;
use App\Models\Order;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use UnitEnum;

class OrderResource extends Resource
{
    protected static ?string $model = Order::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedTruck;

    protected static ?int $navigationSort = 5;

    protected static string|UnitEnum|null $navigationGroup = 'Inventory';

    protected static ?string $recordTitleAttribute = 'order_number';

    /** What the status, total and items of an order are worked out from. */
    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->with(['items.purchases', 'items.supply.packageType', 'items.tool']);
    }

    /** @param  Order|null  $record */
    public static function getRecordTitle(?Model $record): ?string
    {
        return $record?->name();
    }

    public static function getGloballySearchableAttributes(): array
    {
        return ['store', 'order_number', 'tracking', 'items.supply.name', 'items.tool.name'];
    }

    /** @param  Order  $record */
    public static function getGlobalSearchResultDetails(Model $record): array
    {
        return ['Status' => $record->status()->getLabel()];
    }

    /** How many orders are late. */
    public static function getNavigationBadge(): ?string
    {
        return Order::query()->late()->count() ?: null;
    }

    public static function getNavigationBadgeColor(): string
    {
        return 'danger';
    }

    public static function getNavigationBadgeTooltip(): string
    {
        return 'Late orders';
    }

    public static function form(Schema $schema): Schema
    {
        return OrderForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return OrdersTable::configure($table);
    }

    public static function getRelations(): array
    {
        return [
            ItemsRelationManager::class,
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListOrders::route('/'),
            'create' => CreateOrder::route('/create'),
            'edit' => EditOrder::route('/{record}/edit'),
        ];
    }
}
