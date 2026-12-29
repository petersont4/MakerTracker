<?php

namespace App\Mcp\Tools;

use App\Enums\Unit;
use App\Mcp\Present;
use App\Mcp\Refused;
use App\Models\FilamentBrand;
use App\Models\FilamentMaterial;
use App\Models\Location;
use App\Models\PackageType;
use App\Models\Supply;
use App\Models\SupplyCategory;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Arr;
use Illuminate\Validation\Rule;

class SaveSupply extends Change
{
    protected string $description = 'Adds a supply, or changes the one with this id. Fields that are left out stay as they are. This doesn\'t add stock: use save-purchase for what was bought, or count-stock for what is there. 3D printer filament has a brand, material and color instead of a name, unit and package type.';

    /** @var list<string> */
    private array $added = [];

    public function schema(JsonSchema $schema): array
    {
        return [
            'id' => $schema->integer()->description('Leave out to add a new one.'),
            'name' => $schema->string()->description('Not for filament.'),
            'filament_brand' => $schema->string()->description('Only for filament.'),
            'filament_material' => $schema->string()->description('Only for filament, such as PLA.'),
            'filament_color' => $schema->string()->description('Only for filament.'),
            'color_hex' => $schema->string()->nullable()->description('Only for filament, such as #262626.'),
            'category' => $schema->string()->nullable(),
            'unit' => $schema->string()->enum(array_column(Unit::cases(), 'value'))->description('Pieces when it is left out.'),
            'package_type' => $schema->string()->nullable()->description('What it is bought in, such as roll or bottle. Leave out for what is bought by the piece.'),
            'minimum_stock' => $schema->number()->nullable()->description('In its unit. It is low when there is less.'),
            'location_ids' => $schema->array()->items($schema->integer())->description('All of its locations. This replaces the ones it has. What is on spools, rolls or in bottles has one, where new ones go.'),
            'notes' => $schema->string()->nullable(),
            'add_choices' => $schema->boolean()->description('Adds a category, package type, brand or material that isn\'t in list-choices yet. Only when the user agreed to that.'),
        ];
    }

    protected function rules(array $input): array
    {
        return [
            'id' => ['integer', 'exists:supplies,id'],
            'name' => [isset($input['id']) || isset($input['filament_material']) ? 'filled' : 'required', 'string', 'max:255'],
            'filament_brand' => ['filled', 'string', 'max:255'],
            'filament_material' => ['filled', 'string', 'max:255'],
            'filament_color' => ['filled', 'string', 'max:100'],
            'color_hex' => ['nullable', 'hex_color'],
            'category' => ['nullable', 'string', 'max:255'],
            'unit' => [Rule::enum(Unit::class)],
            'package_type' => ['nullable', 'string', 'max:255'],
            'minimum_stock' => ['nullable', 'numeric', 'decimal:0,3', 'min:0', 'max:9999999'],
            'location_ids' => ['array', 'list'],
            'location_ids.*' => ['integer', 'distinct', 'exists:locations,id'],
            'notes' => ['nullable', 'string', 'max:5000'],
            'add_choices' => ['boolean'],
        ];
    }

    protected function run(array $data): array
    {
        $this->added = [];
        $supply = Supply::query()->findOrNew($data['id'] ?? null);
        $this->refuseWrongKind($supply, $data);

        $supply->fill(Arr::only($data, ['name', 'color_hex', 'minimum_stock', 'notes']));
        $add = $data['add_choices'] ?? false;

        foreach ([
            'category' => ['supply_category_id', SupplyCategory::class],
            'package_type' => ['package_type_id', PackageType::class],
            'filament_brand' => ['filament_brand_id', FilamentBrand::class],
            'filament_material' => ['filament_material_id', FilamentMaterial::class],
        ] as $field => [$column, $model]) {
            if (array_key_exists($field, $data)) {
                $supply->{$column} = $this->choice($field, $model, $data[$field], $add)?->getKey();
            }
        }

        if (isset($data['filament_color'])) {
            $supply->color_name = $data['filament_color'];
        }

        if (isset($data['unit'])) {
            $this->changeUnit($supply, Unit::from($data['unit']));
        }

        $this->refuseSameName($supply);
        $locationIds = $data['location_ids'] ?? null;

        if ($locationIds !== null && ($supply->isFilament() || $supply->hasSpools())) {
            if (count($locationIds) > 1) {
                throw new Refused('Only one location can be where new ones go. Each one can be moved on its own with move-stock.');
            }

            $supply->usual_location_id = $locationIds[0] ?? null;
            $locationIds = null;
        }

        $supply->save();

        if ($locationIds !== null) {
            $this->changeLocations($supply, $locationIds);
        }

        return [
            ...Present::supplyDetails($supply),
            ...$this->added === [] ? [] : ['also_added' => $this->added],
        ];
    }

    /** @param  array<string, mixed>  $data */
    private function refuseWrongKind(Supply $supply, array $data): void
    {
        $forFilament = array_intersect_key($data, array_flip(['filament_brand', 'filament_material', 'filament_color', 'color_hex']));
        $forOthers = array_intersect_key($data, array_flip(['name', 'unit', 'package_type']));
        $isFilament = $supply->exists ? $supply->isFilament() : $forFilament !== [];

        if ($isFilament && $forOthers !== []) {
            throw new Refused('Filament has a brand, material and color instead of '.implode(', ', array_keys($forOthers)).'.');
        }

        if (! $isFilament && $forFilament !== []) {
            throw new Refused('This supply isn\'t filament.');
        }

        if ($isFilament && ! $supply->exists && ! isset($data['filament_brand'], $data['filament_material'], $data['filament_color'])) {
            throw new Refused('Filament needs a brand, material and color.');
        }
    }

    /** @param  class-string<Model>  $model */
    private function choice(string $field, string $model, ?string $name, bool $add): ?Model
    {
        if ($name === null) {
            return null;
        }

        $choice = $model::query()->whereRaw('lower(name) = ?', [mb_strtolower($name)])->first();

        if ($choice !== null) {
            return $choice;
        }

        $label = str_replace('_', ' ', $field);

        if (! $add) {
            throw new Refused("There is no {$label} called {$name}. There is: ".$model::query()->orderBy('name')->pluck('name')->implode(', ').'.');
        }

        $this->added[] = "{$label} {$name}";

        return $model::query()->create(['name' => $name]);
    }

    private function changeUnit(Supply $supply, Unit $unit): void
    {
        // Those are tracked in different ways.
        if ($supply->exists && $supply->unit->isWhole() !== $unit->isWhole() && $supply->purchases()->exists()) {
            throw new Refused('This supply has purchases, so it can\'t change between pieces and a weight, length or volume. Add a new supply for that.');
        }

        $supply->unit = $unit;
    }

    private function refuseSameName(Supply $supply): void
    {
        $name = $supply->isFilament()
            ? Supply::filamentName($supply->filament_brand_id, $supply->filament_material_id, $supply->color_name)
            : $supply->name;
        $other = Supply::query()->whereRaw('lower(name) = ?', [mb_strtolower($name)])->whereKeyNot($supply->id)->first();

        if ($other !== null) {
            throw new Refused("There is already a supply called {$other->name}, with id {$other->id}.");
        }
    }

    /** @param  list<int>  $ids */
    private function changeLocations(Supply $supply, array $ids): void
    {
        foreach ($supply->locations->whereNotIn('id', $ids) as $location) {
            /** @var Location $location */
            if ($supply->stockAt($location->id) > 0) {
                throw new Refused("{$location->label()} still has {$supply->unit->format($supply->stockAt($location->id))}. Move that first with move-stock.");
            }
        }

        $supply->locations()->sync($ids);
    }
}
