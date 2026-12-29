<?php

namespace App\Mcp\Tools;

use App\Enums\LocationType;
use App\Mcp\Present;
use App\Mcp\Refused;
use App\Models\Location;
use App\Rules\LeavesRoomOnGrid;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

class SaveLocation extends Change
{
    protected string $description = 'Adds a location, or changes the one with this id. Fields that are left out stay as they are. Drawers and hooks go on a board, compartments in a drawer that has a grid, shelves in shelving, bins on a shelf, and filament sections in a filament row.';

    private const SPOT = ['row', 'column', 'width', 'height'];

    public function schema(JsonSchema $schema): array
    {
        return [
            'id' => $schema->integer()->description('Leave out to add a new one.'),
            'type' => $schema->string()->enum(array_column(LocationType::cases(), 'value'))->description('Only for a new one. It can\'t change later.'),
            'parent_id' => $schema->integer()->description('What it goes inside of. Not for a board, shelving or filament row.'),
            'name' => $schema->string()->nullable()->description('Optional for drawers, hooks and compartments, which are called by their row and column without one.'),
            'color' => $schema->string()->nullable()->description('Such as #facc15, for boards, drawers and hooks.'),
            'row' => $schema->integer()->description('Of its top left corner, counted from the top left of the board or drawer. The first empty spot when row and column are left out.'),
            'column' => $schema->integer(),
            'width' => $schema->integer()->description('In spaces of the grid.'),
            'height' => $schema->integer(),
            'grid_columns' => $schema->integer()->nullable()->description('How many columns a board has, or a drawer that is divided into compartments.'),
            'grid_rows' => $schema->integer()->nullable(),
        ];
    }

    protected function rules(array $input): array
    {
        $spaces = ['integer', 'min:1', 'max:200'];

        return [
            'id' => ['integer', 'exists:locations,id'],
            'type' => [isset($input['id']) ? 'prohibited' : 'required', Rule::enum(LocationType::class)],
            'parent_id' => ['integer', 'exists:locations,id'],
            'name' => ['nullable', 'string', 'max:255'],
            'color' => ['nullable', 'hex_color'],
            ...array_fill_keys(self::SPOT, $spaces),
            'grid_columns' => ['nullable', ...$spaces],
            'grid_rows' => ['nullable', ...$spaces],
        ];
    }

    protected function run(array $data): array
    {
        $location = Location::query()->findOrNew($data['id'] ?? null);
        $location->fill(Arr::except($data, 'id'));

        $parent = $location->parent_id === null ? null : Location::query()->with('children')->find($location->parent_id);
        $this->checkParent($location, $parent);
        $this->checkFields($location, $data);
        $this->checkGrid($location);

        if ($location->type->isOnGrid()) {
            $this->checkSpot($location, $parent);
        } else {
            $this->checkName($location);
        }

        $location->save();

        return Present::location($location->fresh());
    }

    private function checkParent(Location $location, ?Location $parent): void
    {
        $type = $location->type->parent();

        if ($parent?->type !== $type) {
            throw new Refused($type === null
                ? "A {$this->label($location->type)} isn't inside another location."
                : "A {$this->label($location->type)} goes inside a {$this->label($type)}. Give the id of one as parent_id.");
        }

        if ($location->type->isOnGrid() && ! $parent->hasGrid()) {
            throw new Refused("{$parent->label()} has no compartments. Give it grid_columns and grid_rows first.");
        }
    }

    /** @param  array<string, mixed>  $data */
    private function checkFields(Location $location, array $data): void
    {
        $wrong = array_keys(Arr::whereNotNull(Arr::only($data, [
            ...$location->type->isOnGrid() ? [] : self::SPOT,
            ...$location->type->canHaveGrid() ? [] : ['grid_columns', 'grid_rows'],
            ...$location->type->hasColor() ? [] : ['color'],
        ])));

        if ($wrong !== []) {
            throw new Refused("A {$this->label($location->type)} doesn't have ".implode(', ', $wrong).'.');
        }
    }

    private function checkGrid(Location $location): void
    {
        if (! $location->type->canHaveGrid()) {
            return;
        }

        if (($location->grid_columns === null) !== ($location->grid_rows === null) || ($location->type === LocationType::Board && ! $location->hasGrid())) {
            throw new Refused('Give both grid_columns and grid_rows.');
        }

        if ($location->type === LocationType::Drawer && max($location->grid_columns, $location->grid_rows) > 20) {
            throw new Refused('A drawer has at most 20 columns and 20 rows.');
        }

        if ($location->exists) {
            // Refuses to leave out what is on it already.
            Validator::validate($location->only(['grid_columns', 'grid_rows']), [
                'grid_columns' => new LeavesRoomOnGrid($location, 'column', 'width'),
                'grid_rows' => new LeavesRoomOnGrid($location, 'row', 'height'),
            ]);
        }
    }

    private function checkSpot(Location $location, Location $parent): void
    {
        $location->width ??= 1;
        $location->height ??= 1;

        if ($location->row === null && $location->column === null) {
            $location->fill($parent->emptySpot($location->width, $location->height) ?? throw new Refused("{$parent->label()} has no empty spot of this size."));
        }

        if ($location->row === null || $location->column === null) {
            throw new Refused('Give both the row and the column.');
        }

        if ($location->column + $location->width - 1 > $parent->grid_columns || $location->row + $location->height - 1 > $parent->grid_rows) {
            throw new Refused("This goes past the edge. {$parent->label()} has {$parent->grid_columns} columns and {$parent->grid_rows} rows.");
        }

        $inTheWay = $parent->children->first(fn (Location $other) => ! $other->is($location)
            && $other->covers($location->row, $location->column, $location->width, $location->height));

        if ($inTheWay !== null) {
            throw new Refused("\"{$inTheWay->label()}\" is in the way. It starts at {$inTheWay->position()}, and is {$inTheWay->width} wide and {$inTheWay->height} high.");
        }
    }

    private function checkName(Location $location): void
    {
        if ($location->name === null) {
            throw new Refused('Give it a name.');
        }

        if (Location::query()->where('parent_id', $location->parent_id)->where('name', $location->name)->whereKeyNot($location->id)->exists()) {
            throw new Refused('There is already one with this name here.');
        }
    }

    private function label(LocationType $type): string
    {
        return lcfirst($type->getLabel());
    }
}
