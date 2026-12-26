<?php

namespace App\Filament\Resources\FilamentBrands;

use App\Enums\Unit;
use App\Filament\NumberField;
use App\Filament\Resources\FilamentBrands\Pages\ManageFilamentBrands;
use App\Models\EmptySpool;
use App\Models\FilamentBrand;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Field;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

/** One page: brands and what their empty spools weigh are managed in small windows on top of the list. */
class FilamentBrandResource extends Resource
{
    protected static ?string $model = FilamentBrand::class;

    protected static ?string $modelLabel = 'brand';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCircleStack;

    protected static ?int $navigationSort = 5;

    protected static string|UnitEnum|null $navigationGroup = 'Settings';

    protected static ?string $navigationLabel = 'Filament brands';

    protected static ?string $recordTitleAttribute = 'name';

    protected static bool $isGloballySearchable = false;

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(1)->components(self::fields());
    }

    /** @return array<Field> */
    public static function fields(): array
    {
        return [
            TextInput::make('name')
                ->required()
                ->trim()
                ->maxLength(100)
                ->unique(FilamentBrand::class, 'name', ignoreRecord: true),
            Repeater::make('emptySpools')
                ->label('Empty spools')
                ->helperText('What a spool weighs without filament. Add one for each type, such as plastic and cardboard.')
                ->relationship()
                ->columns(2)
                ->schema(self::emptySpoolFields())
                ->defaultItems(0)
                ->reorderable(false)
                ->addActionLabel('Add empty spool'),
        ];
    }

    /** @return array<Field> */
    public static function emptySpoolFields(): array
    {
        return [
            TextInput::make('name')
                ->label('Type')
                ->placeholder('Plastic')
                ->required()
                ->trim()
                ->maxLength(100),
            NumberField::make('weight', decimals: fn () => 2)
                ->label('Weight')
                ->suffix(Unit::Grams->symbol())
                ->rule('gt:0')
                ->required(),
        ];
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with('emptySpools'))
            ->defaultSort('name')
            ->columns([
                TextColumn::make('name')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('emptySpools')
                    ->label('Empty spools')
                    ->state(fn (FilamentBrand $record) => $record->emptySpools->sortBy('name')->map(fn (EmptySpool $emptySpool) => $emptySpool->label())->values()->all())
                    ->listWithLineBreaks()
                    ->placeholder('None'),
                TextColumn::make('supplies_count')
                    ->label('Filaments')
                    ->counts('supplies')
                    ->sortable(),
            ])
            ->recordActions([
                EditAction::make(),
                DeleteAction::make()
                    ->link()
                    ->disabled(fn (FilamentBrand $record) => $record->supplies()->exists())
                    ->tooltip(fn (FilamentBrand $record) => $record->supplies()->exists()
                        ? 'Filaments use this one. Choose something else on those first.'
                        : null),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ManageFilamentBrands::route('/'),
        ];
    }
}
