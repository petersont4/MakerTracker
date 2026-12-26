<?php

namespace App\Filament\Resources\PackageTypes;

use App\Filament\Resources\PackageTypes\Pages\ManagePackageTypes;
use App\Models\PackageType;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Support\Str;
use UnitEnum;

/** One page: package types are added, renamed and deleted in small windows on top of the list. */
class PackageTypeResource extends Resource
{
    protected static ?string $model = PackageType::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedArchiveBox;

    protected static ?int $navigationSort = 4;

    protected static string|UnitEnum|null $navigationGroup = 'Settings';

    protected static ?string $navigationLabel = 'Package types';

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
            // Stored in lowercase, so check for duplicates the same way.
            ->mutateStateForValidationUsing(fn (?string $state) => Str::lower(trim($state ?? '')))
            ->unique(PackageType::class, 'name', ignoreRecord: true);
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
                    // The purchases of those supplies are priced per spool, bottle and so on.
                    ->disabled(fn (PackageType $record) => $record->supplies()->exists())
                    ->tooltip(fn (PackageType $record) => $record->supplies()->exists()
                        ? 'Supplies use this one. Choose something else on those first.'
                        : null),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ManagePackageTypes::route('/'),
        ];
    }
}
