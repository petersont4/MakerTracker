<?php

namespace App\Filament\Resources\Supplies\Schemas;

use App\Enums\Unit;
use App\Filament\Items\ItemFields;
use App\Filament\Locations\LocationField;
use App\Filament\NumberField;
use App\Filament\Purchases\FirstPurchaseSection;
use App\Filament\Resources\PackageTypes\PackageTypeResource;
use App\Filament\Resources\SupplyCategories\SupplyCategoryResource;
use App\Filament\Spools\FilamentFields;
use App\Models\PackageType;
use App\Models\Supply;
use Closure;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Group;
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
                        Group::make(FilamentFields::make())
                            ->visible(self::isFilament(...))
                            ->columns(2)
                            ->columnSpanFull(),
                        TextInput::make('name')
                            ->required()
                            ->trim()
                            ->maxLength(255)
                            ->unique(ignoreRecord: true)
                            ->validationMessages(['unique' => 'There is already a supply with this name. Add a purchase to that one instead.'])
                            ->hidden(self::isFilament(...))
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
                            ->hidden(self::isFilament(...))
                            ->rule(fn (?Supply $record) => function (string $attribute, mixed $value, Closure $fail) use ($record) {
                                // Those are tracked in different ways.
                                if ($record !== null && $record->unit->isWhole() !== self::unit($value)->isWhole() && $record->purchases()->exists()) {
                                    $fail('This supply has purchases, so it can\'t change between pieces and a weight, length or volume. Add a new supply for that.');
                                }
                            })
                            ->helperText(fn (string $operation, Get $get) => match (true) {
                                $operation === 'edit' => 'Changing this keeps the numbers in its purchases as they are.',
                                self::unit($get('unit')) === Unit::Grams => 'Add 3D printer filament on the Filament page instead.',
                                default => null,
                            }),
                        Select::make('package_type_id')
                            ->label('Package type')
                            ->placeholder('None')
                            ->relationship('packageType', 'name')
                            ->searchable()
                            ->preload()
                            ->live()
                            ->hidden(self::isFilament(...))
                            ->createOptionForm([PackageTypeResource::nameField()])
                            ->createOptionModalHeading('New package type')
                            ->createOptionAction(fn (Action $action) => $action->label('New package type')),
                        NumberField::make('minimum_stock', decimals: fn () => 3)
                            ->label('Minimum stock')
                            ->helperText('The supply is marked as low when there is less than this.')
                            ->suffix(fn (Get $get, ?Supply $record) => (self::isFilament($record) ? Unit::Grams : self::unit($get('unit')))->symbol())
                            ->minValue(0)
                            ->columnSpanFull(),
                        LocationField::make()->hidden(self::hasSpools(...)),
                        LocationField::usual()->visible(self::hasSpools(...)),
                        ItemFields::image(),
                        ItemFields::purchaseLinks(),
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

    private static function isFilament(?Supply $record): bool
    {
        return $record?->isFilament() ?? false;
    }

    /** Whether each spool, roll or bottle has a location of its own. */
    private static function hasSpools(Get $get, ?Supply $record): bool
    {
        return self::isFilament($record) || ! self::unit($get('unit'))->isWhole();
    }

    /** The form holds the unit as text or as a Unit, depending on where it came from. */
    private static function unit(mixed $state): Unit
    {
        return $state instanceof Unit ? $state : Unit::tryFrom((string) $state) ?? Unit::Pieces;
    }
}
