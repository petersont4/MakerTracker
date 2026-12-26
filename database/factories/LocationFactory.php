<?php

namespace Database\Factories;

use App\Enums\LocationType;
use App\Models\Location;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Makes a wall board, unless one of the other types is asked for. What the place is inside of is
 * made too, or can be passed: Location::factory()->drawer()->for($board, 'parent').
 *
 * @extends Factory<Location>
 */
class LocationFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'type' => LocationType::Board,
            'name' => fake()->unique()->words(2, true),
            'grid_columns' => 20,
            'grid_rows' => 20,
        ];
    }

    public function drawer(int $row = 1, int $column = 1, int $width = 4, int $height = 2): static
    {
        return $this->inside(LocationType::Drawer, self::new())->state(compact('row', 'column', 'width', 'height'));
    }

    public function hook(int $row = 1, int $column = 1): static
    {
        return $this->inside(LocationType::Hook, self::new())->state(compact('row', 'column') + ['width' => 1, 'height' => 1]);
    }

    /** Divides a drawer into compartments. */
    public function divided(int $columns = 4, int $rows = 4): static
    {
        return $this->state(['grid_columns' => $columns, 'grid_rows' => $rows]);
    }

    public function compartment(int $row = 1, int $column = 1): static
    {
        return $this->inside(LocationType::Compartment, self::new()->drawer()->divided())
            ->state(compact('row', 'column') + ['width' => 1, 'height' => 1]);
    }

    public function shelving(): static
    {
        return $this->inside(LocationType::Shelving);
    }

    public function shelf(): static
    {
        return $this->inside(LocationType::Shelf, self::new()->shelving());
    }

    public function bin(): static
    {
        return $this->inside(LocationType::Bin, self::new()->shelf());
    }

    public function filamentRow(): static
    {
        return $this->inside(LocationType::FilamentRow);
    }

    public function filamentSection(): static
    {
        return $this->inside(LocationType::FilamentSection, self::new()->filamentRow());
    }

    private function inside(LocationType $type, ?self $parent = null): static
    {
        return $this->state(fn (array $attributes) => [
            'type' => $type,
            // Not when for() already gave one.
            'parent_id' => $attributes['parent_id'] ?? $parent,
            'grid_columns' => null,
            'grid_rows' => null,
        ]);
    }
}
