<?php

namespace App\Filament\Resources\FilamentMaterials;

use App\Filament\Resources\FilamentMaterials\Pages\ManageFilamentMaterials;
use App\Models\FilamentMaterial;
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

/** One page: materials are added, renamed and deleted in small windows on top of the list. */
class FilamentMaterialResource extends Resource
{
    protected static ?string $model = FilamentMaterial::class;

    protected static ?string $modelLabel = 'material';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBeaker;

    protected static ?int $navigationSort = 5;

    protected static string|UnitEnum|null $navigationGroup = 'Settings';

    protected static ?string $navigationLabel = 'Filament materials';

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
            ->maxLength(50)
            ->unique(FilamentMaterial::class, 'name', ignoreRecord: true);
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
                    ->label('Filaments')
                    ->counts('supplies')
                    ->sortable(),
            ])
            ->recordActions([
                EditAction::make(),
                DeleteAction::make()
                    ->link()
                    ->disabled(fn (FilamentMaterial $record) => $record->supplies()->exists())
                    ->tooltip(fn (FilamentMaterial $record) => $record->supplies()->exists()
                        ? 'Filaments use this one. Choose something else on those first.'
                        : null),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ManageFilamentMaterials::route('/'),
        ];
    }
}
