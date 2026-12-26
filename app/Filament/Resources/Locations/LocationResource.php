<?php

namespace App\Filament\Resources\Locations;

use App\Filament\Resources\Locations\Pages\ListLocations;
use App\Filament\Resources\Locations\Pages\ViewLocation;
use App\Filament\Resources\Locations\Schemas\LocationForm;
use App\Filament\Resources\Locations\Tables\LocationsTable;
use App\Models\Location;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use UnitEnum;

class LocationResource extends Resource
{
    protected static ?string $model = Location::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedArchiveBox;

    protected static ?int $navigationSort = 4;

    protected static string|UnitEnum|null $navigationGroup = 'Inventory';

    protected static ?string $recordTitleAttribute = 'name';

    public static function form(Schema $schema): Schema
    {
        return LocationForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return LocationsTable::configure($table);
    }

    /** @param  Location|null  $record */
    public static function getRecordTitle(?Model $record): string
    {
        return $record?->label() ?? static::getModelLabel();
    }

    // The search box at the top of every page

    public static function getGlobalSearchEloquentQuery(): Builder
    {
        return parent::getGlobalSearchEloquentQuery()->with('parent.parent');
    }

    /** @param  Location  $record */
    public static function getGlobalSearchResultTitle(Model $record): string
    {
        return $record->fullName();
    }

    /** @param  Location  $record */
    public static function getGlobalSearchResultDetails(Model $record): array
    {
        return array_filter([$record->type->getLabel() => $record->position()]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListLocations::route('/'),
            'view' => ViewLocation::route('/{record}'),
        ];
    }
}
