<?php

namespace App\Filament\Resources\Locations\Schemas;

use App\Enums\LocationType;
use App\Filament\PhotoField;
use App\Models\Location;
use App\Rules\LeavesRoomOnGrid;
use Closure;
use Filament\Forms\Components\ColorPicker;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\ToggleButtons;
use Filament\Schemas\Components\Fieldset;
use Filament\Schemas\Components\Html;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;

/** The form for every type of place. It shows the fields that fit the type. */
class LocationForm
{
    /** The largest grid, which is 5 meters of Multiboard. */
    private const MAX_BOARD_SPACES = 200;

    private const MAX_COMPARTMENTS = 20;

    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->columns(2)
            ->components([
                self::type(),
                Hidden::make('parent_id')
                    ->visibleOn('create')
                    ->dehydrated(false),
                self::movesTo(),
                self::name(),
                self::color(),
                self::position(),
                self::boardSize(),
                self::compartments(),
                PhotoField::make('photo', Location::PHOTO_DISK, Location::PHOTO_FOLDER)
                    ->label('Photo (optional)')
                    ->validationAttribute('photo')
                    ->columnSpanFull(),
            ]);
    }

    /**
     * What the form starts with when something is added inside a place.
     *
     * @param  array<string, mixed>  $clicked  The row and column that were clicked on the map, if any
     * @return array<string, mixed>
     */
    public static function startingValues(Location $parent, array $clicked = []): array
    {
        $type = LocationType::inside($parent->type)[0];
        $values = ['parent_id' => $parent->id, 'type' => $type->value];

        // The last one that was added is the best guess for the next one.
        $last = $parent->children->where('type', $type)->sortBy('id')->last();

        if ($type->isOnGrid()) {
            $size = ['width' => $last->width ?? 1, 'height' => $last->height ?? 1];
            $spot = isset($clicked['row'], $clicked['column'])
                ? ['row' => (int) $clicked['row'], 'column' => (int) $clicked['column']]
                : $parent->emptySpot(...$size) ?? [];

            return [...$values, ...$size, ...$spot, 'color' => $last?->color];
        }

        return [...$values, 'name' => self::nextName($type, $parent->sortedChildren()->last()?->name)];
    }

    /**
     * What stays in the form after "Create & create another".
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public static function valuesForAnother(Location $parent, array $data): array
    {
        $type = self::typeFrom($data['type']);
        $values = ['parent_id' => $parent->id, 'type' => $type->value];

        if (! $type->isOnGrid()) {
            return [...$values, 'name' => self::nextName($type, $data['name'])];
        }

        // This runs before the new one is saved, so count it as if it were already there.
        $new = new Location($data);
        ['row' => $row, 'column' => $column, 'width' => $width, 'height' => $height] = $new;
        $withNew = (clone $parent)->setRelation('children', $parent->children->concat([$new]));

        return [
            ...$values,
            'color' => $data['color'] ?? null,
            'width' => $width,
            'height' => $height,
            ...$withNew->emptySpot($width, $height, $row, $column + $width) ?? ['row' => null, 'column' => null],
        ];
    }

    private static function nextName(LocationType $type, ?string $last): ?string
    {
        if (! $type->isNumbered()) {
            return null;
        }

        return $last === null ? $type->getLabel().' 1' : Location::nameAfter($last);
    }

    // The fields

    /** Which types there are depends on the place it is inside of. It can't change later. */
    private static function type(): ToggleButtons
    {
        $options = fn (Get $get) => LocationType::inside(self::parent($get)?->type);

        return ToggleButtons::make('type')
            ->label('Type')
            ->validationAttribute('type')
            ->columnSpanFull()
            ->inline()
            ->options(fn (Get $get) => collect($options($get))->mapWithKeys(fn (LocationType $type) => [$type->value => $type->getLabel()]))
            ->default(LocationType::Board->value)
            ->required()
            ->live()
            ->hidden(fn (Get $get, string $operation) => $operation !== 'create' || count($options($get)) === 1)
            ->dehydratedWhenHidden(fn (string $operation) => $operation === 'create')
            // A numbered type gets its next number, unless something else was typed.
            ->afterStateUpdated(function (Get $get, callable $set) {
                $type = self::typeFrom($get('type'));

                if ($type->parent() === null) {
                    $names = Location::query()->where('type', $type)->pluck('name')->sort(SORT_NATURAL | SORT_FLAG_CASE);
                    $set('name', self::nextName($type, $names->last()));
                }
            });
    }

    private static function movesTo(): Select
    {
        return Select::make('parent_id')
            ->label('Parent location')
            ->visible(fn (Get $get, string $operation) => $operation === 'edit' && self::typeFrom($get('type'))->parent() !== null)
            ->columnSpanFull()
            ->options(fn (Get $get, ?Location $record) => Location::query()
                ->with('parent.parent')
                ->where('type', self::typeFrom($get('type'))->parent())
                ->get()
                // A compartment only fits in a drawer that has compartments.
                ->filter(fn (Location $location) => $location->hasGrid() || ! $location->type->canHaveGrid() || $location->id === $record?->parent_id)
                ->mapWithKeys(fn (Location $location) => [$location->id => $location->fullName()])
                ->sort(SORT_NATURAL | SORT_FLAG_CASE))
            ->searchable()
            ->required()
            ->live();
    }

    private static function name(): TextInput
    {
        return TextInput::make('name')
            ->label(fn (Get $get) => self::typeFrom($get('type'))->isOnGrid() ? 'Name (optional)' : 'Name')
            ->validationAttribute('name')
            ->helperText(fn (Get $get) => self::typeFrom($get('type'))->isOnGrid() ? 'Without one, it is called by its row and column.' : null)
            ->required(fn (Get $get) => ! self::typeFrom($get('type'))->isOnGrid())
            ->trim()
            ->maxLength(255)
            ->rule(fn (Get $get, ?Location $record) => function (string $attribute, mixed $value, Closure $fail) use ($get, $record) {
                // On a grid the position tells two places with the same label apart.
                if (self::typeFrom($get('type'))->isOnGrid()) {
                    return;
                }

                $isTaken = Location::query()
                    ->where('parent_id', $get('parent_id'))
                    ->where('name', $value)
                    ->whereKeyNot($record?->id)
                    ->exists();

                if ($isTaken) {
                    $fail('There is already one with this name here.');
                }
            });
    }

    private static function color(): ColorPicker
    {
        return ColorPicker::make('color')
            ->label('Color (optional)')
            ->validationAttribute('color')
            ->visible(fn (Get $get) => self::typeFrom($get('type'))->hasColor())
            ->hexColor()
            ->belowContent(fn (ColorPicker $component) => Html::make(view('filament.color-swatches', [
                'colors' => self::colors(),
                'statePath' => $component->getStatePath(),
            ])));
    }

    /**
     * Colors to pick with one click: the ones in use, and a few to start with.
     *
     * @return list<string>
     */
    private static function colors(): array
    {
        return Location::query()
            ->whereNotNull('color')
            ->groupBy('color')
            ->orderByRaw('count(*) desc')
            ->limit(12)
            ->pluck('color')
            ->merge(['#facc15', '#4ade80', '#f97316', '#dc2626', '#1d4ed8', '#ffffff', '#262626'])
            ->map(strtolower(...))
            ->unique()
            ->values()
            ->all();
    }

    private static function position(): Fieldset
    {
        return Fieldset::make('Position and size')
            // There is nothing to place it on when it was imported and the board or drawer has no size yet.
            ->visible(fn (Get $get) => self::typeFrom($get('type'))->isOnGrid() && (self::parent($get)?->hasGrid() ?? true))
            ->columnSpanFull()
            ->columns(['default' => 2, 'lg' => 4])
            ->schema([
                self::number('row')
                    ->required(self::needsPosition(...))
                    ->rule(fn (Get $get, ?Location $record) => function (string $attribute, mixed $value, Closure $fail) use ($get, $record) {
                        $inTheWay = self::inTheWay($get, $record);

                        if ($inTheWay !== null) {
                            $fail("\"{$inTheWay->label()}\" is in the way. It starts at {$inTheWay->position()}, and is {$inTheWay->width} wide and {$inTheWay->height} high.");
                        }
                    }),
                self::number('column')
                    ->required(self::needsPosition(...)),
                self::number('width')
                    ->default(1)
                    ->rule(fn (Get $get) => self::fits($get, 'column', 'grid_columns', 'columns')),
                self::number('height')
                    ->default(1)
                    ->rule(fn (Get $get) => self::fits($get, 'row', 'grid_rows', 'rows')),
                Html::make('Row and column are where its top left corner is, counted from the top left. Width and height are in spaces.')
                    ->columnSpanFull(),
            ]);
    }

    /** Something that was imported can be changed without giving it a position, but not with half of one. */
    private static function needsPosition(Get $get, ?Location $record): bool
    {
        return $record === null || $record->isPlaced() || filled($get('row')) || filled($get('column'));
    }

    private static function boardSize(): Fieldset
    {
        return Fieldset::make('Board size')
            ->visible(fn (Get $get) => self::typeFrom($get('type')) === LocationType::Board)
            ->columnSpanFull()
            ->schema([
                self::gridSize('grid_columns', 'Columns', self::MAX_BOARD_SPACES)->required(),
                self::gridSize('grid_rows', 'Rows', self::MAX_BOARD_SPACES)->required(),
                Html::make('Count the holes across and down. Multiboard holes are 25 mm apart, so 1 meter is 40.')
                    ->columnSpanFull(),
            ]);
    }

    private static function compartments(): Fieldset
    {
        return Fieldset::make('Compartments (optional)')
            ->visible(fn (Get $get) => self::typeFrom($get('type')) === LocationType::Drawer)
            ->columnSpanFull()
            ->schema([
                self::gridSize('grid_columns', 'Columns', self::MAX_COMPARTMENTS)->requiredWith('grid_rows'),
                self::gridSize('grid_rows', 'Rows', self::MAX_COMPARTMENTS)->requiredWith('grid_columns'),
                Html::make('How the inside of the drawer is divided, looking down into it. Leave empty if it isn\'t.')
                    ->columnSpanFull(),
            ]);
    }

    private static function number(string $name): TextInput
    {
        return TextInput::make($name)
            ->integer()
            ->minValue(1)
            ->maxValue(self::MAX_BOARD_SPACES)
            ->required();
    }

    /** One side of a grid, which can't get smaller than what is already on it. */
    private static function gridSize(string $name, string $label, int $max): TextInput
    {
        [$start, $size] = $name === 'grid_columns' ? ['column', 'width'] : ['row', 'height'];

        return TextInput::make($name)
            ->label($label)
            ->validationAttribute(lcfirst($label))
            ->integer()
            ->minValue(1)
            ->maxValue($max)
            ->validationMessages(['required_with' => 'Fill in both, or leave both empty.'])
            ->rule(fn (?Location $record) => new LeavesRoomOnGrid($record, $start, $size));
    }

    // Checks

    /** Whether it stays inside the edge of the grid it is on. */
    private static function fits(Get $get, string $start, string $gridSize, string $label): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail) use ($get, $start, $gridSize, $label) {
            $available = self::parent($get)?->{$gridSize} ?? 0;

            if ((int) $get($start) + (int) $value - 1 > $available) {
                $fail("This goes past the edge. There are {$available} {$label}.");
            }
        };
    }

    private static function inTheWay(Get $get, ?Location $record): ?Location
    {
        if (blank($get('row')) || blank($get('column'))) {
            return null;
        }

        $rectangle = array_map(fn (string $field) => (int) $get($field), ['row', 'column', 'width', 'height']);

        return self::parent($get)?->sortedChildren()->first(
            fn (Location $other) => ! $other->is($record) && $other->covers(...$rectangle),
        );
    }

    private static function parent(Get $get): ?Location
    {
        return Location::query()->with('children')->find($get('parent_id'));
    }

    private static function typeFrom(LocationType|string|null $type): LocationType
    {
        return $type instanceof LocationType ? $type : LocationType::tryFrom($type ?? '') ?? LocationType::Board;
    }
}
