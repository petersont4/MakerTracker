<?php

namespace App\Filament\Resources\SupplyCategories;

use App\Filament\Resources\SupplyCategories\Pages\ManageSupplyCategories;
use App\Models\SupplyCategory;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use UnitEnum;

/** One page: categories are added, renamed and deleted in small windows on top of the list. */
class SupplyCategoryResource extends Resource
{
    protected static ?string $model = SupplyCategory::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedTag;

    protected static ?int $navigationSort = 3;

    protected static string|UnitEnum|null $navigationGroup = 'Settings';

    protected static ?string $navigationLabel = 'Supply categories';

    protected static ?string $recordTitleAttribute = 'name';

    protected static bool $isGloballySearchable = false;

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(1)->components([self::nameField()]);
    }

    public static function nameField(): TextInput
    {
        return TextInput::make('name')
            ->required()
            ->trim()
            ->maxLength(255)
            ->unique(SupplyCategory::class, 'name', ignoreRecord: true);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('name')
            ->columns([
                TextColumn::make('name')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('supplies_count')
                    ->label('Supplies')
                    ->counts('supplies')
                    ->sortable(),
            ])
            ->recordActions([
                EditAction::make(),
                DeleteAction::make()
                    ->link()
                    ->modalDescription('Supplies in this category are kept, without a category.'),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ManageSupplyCategories::route('/'),
        ];
    }
}
