<?php

namespace App\Filament\Orders;

use App\Enums\Unit;
use App\Filament\Purchases\PurchaseFields;
use App\Filament\Spools\FilamentFields;
use App\Models\OrderItem;
use App\Models\PackageType;
use App\Models\Supply;
use App\Models\Tool;
use Closure;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Group;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Illuminate\Support\Arr;

/**
 * One item on an order: a tool or a supply, how much of it, and what it costs.
 *
 * The dropdown has both the tools and the supplies, so its values are texts such as "supply:12".
 */
class OrderItemFields
{
    /** @return array<Component> */
    public static function make(): array
    {
        return [
            self::item(),
            Group::make()
                ->columns(2)
                ->columnSpanFull()
                ->schema(fn (Get $get) => PurchaseFields::quantityAndCost(
                    fn () => self::find($get('item'))?->purchaseUnit() ?? Unit::Pieces,
                    fn () => self::find($get('item'))?->purchasePackage(),
                )),
        ];
    }

    /**
     * Turns what was filled in into what an OrderItem holds. An item that can't change isn't in it.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public static function toRecord(array $data): array
    {
        $item = self::find($data['item'] ?? null);

        return Arr::except($data, 'item') + ($item === null ? [] : [
            'supply_id' => $item instanceof Supply ? $item->id : null,
            'tool_id' => $item instanceof Tool ? $item->id : null,
            'package_size' => 1,
        ]);
    }

    /** The value of a tool or supply in the dropdown. */
    public static function key(Tool|Supply $item): string
    {
        return ($item instanceof Supply ? 'supply:' : 'tool:').$item->id;
    }

    public static function find(?string $key): Tool|Supply|null
    {
        [$type, $id] = explode(':', $key ?? '') + [1 => null];

        return match ($type) {
            'supply' => Supply::query()->with('packageType')->find($id),
            'tool' => Tool::query()->find($id),
            default => null,
        };
    }

    private static function item(): Select
    {
        return Select::make('item')
            ->options(fn () => array_filter([
                'Supplies' => self::names(Supply::class),
                'Tools' => self::names(Tool::class),
            ]))
            ->searchable()
            ->required()
            ->live()
            // What is in one package is usually the same as the last time.
            ->afterStateUpdated(fn (?string $state, Set $set) => $set('package_size', self::usualSize($state)))
            ->disabled(fn (mixed $record) => $record instanceof OrderItem && $record->isHandled())
            ->noOptionsMessage('Use the + button to add one.')
            ->noSearchResultsMessage('Not in the list yet. Use the + button to add it.')
            ->createOptionForm(self::newItemFields())
            ->createOptionUsing(fn (array $data) => self::key(match ($data['type']) {
                'tool' => Tool::query()->create(Arr::only($data, 'name')),
                'filament' => Supply::query()->create(Arr::except($data, 'type')),
                default => Supply::query()->create(Arr::only($data, ['name', 'unit', 'package_type_id'])),
            }))
            ->createOptionModalHeading('New item')
            ->createOptionAction(fn (Action $action) => $action->label('New item'))
            ->columnSpanFull();
    }

    /** @return array<Component> */
    private static function newItemFields(): array
    {
        $isSupply = fn (Get $get) => $get('type') === 'supply';

        return [
            Select::make('type')
                ->options(['supply' => 'Supply', 'filament' => 'Filament', 'tool' => 'Tool'])
                ->default('supply')
                ->selectablePlaceholder(false)
                ->required()
                ->live(),
            TextInput::make('name')
                ->visible(fn (Get $get) => $get('type') !== 'filament')
                ->required()
                ->trim()
                ->maxLength(255)
                ->rule(fn (Get $get) => function (string $attribute, string $value, Closure $fail) use ($get, $isSupply) {
                    if ($isSupply($get) && Supply::query()->where('name', $value)->exists()) {
                        $fail('There is already a supply with this name. Choose it in the list instead.');
                    }
                }),
            Select::make('unit')
                ->options(Unit::class)
                ->default(Unit::Pieces)
                ->selectablePlaceholder(false)
                ->required()
                ->visible($isSupply),
            Select::make('package_type_id')
                ->label('Package type')
                ->placeholder('None')
                ->options(fn () => PackageType::query()->orderBy('name')->pluck('name', 'id'))
                ->searchable()
                ->visible($isSupply),
            // The brand, material and color make its name.
            Group::make(FilamentFields::forNew())
                ->model(Supply::class)
                ->columns(2)
                ->visible(fn (Get $get) => $get('type') === 'filament'),
        ];
    }

    /**
     * @param  class-string<Tool|Supply>  $model
     * @return array<string, string>
     */
    private static function names(string $model): array
    {
        return $model::query()->orderBy('name')->get()
            ->mapWithKeys(fn (Tool|Supply $item) => [self::key($item) => $item->name])
            ->all();
    }

    private static function usualSize(?string $key): ?float
    {
        $item = self::find($key);

        return $item?->purchasePackage() === null
            ? null
            : $item->purchases()->latest('id')->value('package_size')
                ?? $item->orderItems()->latest('id')->value('package_size')
                ?? ($item instanceof Supply && $item->isFilament() ? FilamentFields::usualWeight() : null);
    }
}
