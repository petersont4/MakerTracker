<?php

namespace App\Filament\Resources\Supplies\Schemas;

use App\Enums\Unit;
use App\Filament\Locations\LocationField;
use App\Filament\NumberField;
use App\Filament\Purchases\FirstPurchaseSection;
use App\Filament\Resources\PackageTypes\PackageTypeResource;
use App\Filament\Resources\SupplyCategories\SupplyCategoryResource;
use App\Models\PackageType;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;

class SupplyForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make()
                    ->columns(2)
                    ->columnSpanFull()
                    ->schema([
                        TextInput::make('name')
                            ->required()
                            ->trim()
                            ->maxLength(255)
                            ->unique(ignoreRecord: true)
                            ->validationMessages(['unique' => 'There is already a supply with this name. Add a purchase to that one instead.'])
                            ->columnSpanFull(),
                        Select::make('supply_category_id')
                            ->label('Category')
                            ->relationship('category', 'name')
                            ->searchable()
                            ->preload()
                            ->createOptionForm([SupplyCategoryResource::nameField()])
                            ->createOptionModalHeading('New category')
                            ->createOptionAction(fn (Action $action) => $action->label('New category'))
                            ->columnSpanFull(),
                        Select::make('unit')
                            ->label('Unit')
                            ->options(Unit::class)
                            ->default(Unit::Pieces)
                            ->selectablePlaceholder(false)
                            ->required()
                            ->live()
                            ->helperText(fn (string $operation) => $operation === 'edit'
                                ? 'Changing this keeps the numbers in its purchases as they are.'
                                : null),
                        Select::make('package_type_id')
                            ->label('Package type')
                            ->placeholder('None')
                            ->relationship('packageType', 'name')
                            ->searchable()
                            ->preload()
                            ->live()
                            ->createOptionForm([PackageTypeResource::nameField()])
                            ->createOptionModalHeading('New package type')
                            ->createOptionAction(fn (Action $action) => $action->label('New package type')),
                        NumberField::make('minimum_stock', decimals: fn () => 3)
                            ->label('Minimum stock')
                            ->helperText('The supply is marked as low when there is less than this.')
                            ->suffix(fn (Get $get) => self::unit($get('unit'))->symbol())
                            ->minValue(0)
                            ->columnSpanFull(),
                        LocationField::make(),
                        Textarea::make('notes')
                            ->autosize()
                            ->maxLength(5000)
                            ->columnSpanFull(),
                    ]),
                FirstPurchaseSection::make(
                    fn (Get $get) => self::unit($get('unit')),
                    fn (Get $get) => PackageType::query()->find($get('package_type_id'))?->name,
                    goesInStock: true,
                ),
            ]);
    }

    /** The form holds the unit as text or as a Unit, depending on where it came from. */
    private static function unit(mixed $state): Unit
    {
        return $state instanceof Unit ? $state : Unit::tryFrom((string) $state) ?? Unit::Pieces;
    }
}
