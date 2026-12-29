<?php

namespace App\Filament\Orders;

use App\Enums\Unit;
use App\Filament\Purchases\PurchaseFields;
use App\Filament\Spools\FilamentFields;
use App\Models\NeededSupply;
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
use Illuminate\Support\Collection;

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
            self::projects(),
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

        return Arr::except($data, ['item', 'needed']) + ($item === null ? [] : [
            ...self::ids($item),
            'package_size' => 1,
        ]);
    }

    /** @return array{supply_id: ?int, tool_id: ?int} What an OrderItem holds about its item. */
    public static function ids(Tool|Supply $item): array
    {
        return [
            'supply_id' => $item instanceof Supply ? $item->id : null,
            'tool_id' => $item instanceof Tool ? $item->id : null,
        ];
    }

    /** @return list<int> The ids of the NeededSupply records of projects that have it on their order list. */
    public static function projectsThatNeed(Tool|Supply $item): array
    {
        return self::neededOptions($item, null)->keys()->all();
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

    /** Which projects it is for. Only the ones that have it on their order list can be chosen. */
    private static function projects(): Select
    {
        $options = fn (Get $get, mixed $record) => self::neededOptions(self::find($get('item')), $record instanceof OrderItem ? $record : null);

        return Select::make('needed')
            ->label('Projects')
            ->multiple()
            ->options($options)
            ->placeholder('None')
            ->visible(fn (Get $get, mixed $record) => $options($get, $record)->isNotEmpty())
            ->columnSpanFull();
    }

    /** @return Collection<int, string> Such as "Desk lamp: 8 pcs", by the id of the NeededSupply. */
    private static function neededOptions(Tool|Supply|null $item, ?OrderItem $record): Collection
    {
        if (! $item instanceof Supply) {
            return collect();
        }

        $onThisOrder = $record === null ? collect() : $record->neededSupplies()->get()->toBase()
            ->mapWithKeys(fn (NeededSupply $needed) => [$needed->id => (float) $needed->pivot->quantity]);

        return $item->neededSupplies()->ofOpenProjects()->with('project')->orderBy('id')->get()->toBase()
            ->mapWithKeys(fn (NeededSupply $needed) => [$needed->id => [
                'name' => $needed->project->name,
                'quantity' => round($needed->to_order + $onThisOrder->get($needed->id, 0), 3),
            ]])
            ->filter(fn (array $option) => $option['quantity'] > 0)
            ->map(fn (array $option) => "{$option['name']}: {$item->unit->format($option['quantity'])}");
    }

    private static function item(): Select
    {
        return self::itemSelect()
            ->required()
            ->live()
            // What is in one package is usually the same as the last time.
            ->afterStateUpdated(function (?string $state, Set $set) {
                $item = self::find($state);
                $set('package_size', $item === null ? null : self::usualSize($item));
                $set('needed', self::neededOptions($item, null)->keys()->map(strval(...))->all());
            })
            ->disabled(fn (mixed $record) => $record instanceof OrderItem && $record->isHandled());
    }

    /** All supplies and tools, with a button to add one. */
    public static function itemSelect(): Select
    {
        return Select::make('item')
            ->options(fn () => array_filter([
                'Supplies' => self::names(Supply::class),
                'Tools' => self::names(Tool::class),
            ]))
            ->searchable()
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

    /** How much was in one package the last time. Null when it doesn't come in packages, or was never bought. */
    public static function usualSize(Tool|Supply $item): ?float
    {
        return $item->purchasePackage() === null
            ? null
            : $item->purchases()->latest('id')->value('package_size')
                ?? $item->orderItems()->latest('id')->value('package_size')
                ?? ($item instanceof Supply && $item->isFilament() ? FilamentFields::usualWeight() : null);
    }
}
