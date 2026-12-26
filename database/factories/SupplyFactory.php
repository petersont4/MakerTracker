<?php

namespace Database\Factories;

use App\Enums\Unit;
use App\Models\FilamentBrand;
use App\Models\FilamentMaterial;
use App\Models\Supply;
use App\Models\SupplyCategory;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Supply>
 */
class SupplyFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->unique()->words(3, true),
            'supply_category_id' => SupplyCategory::factory(),
            'unit' => Unit::Pieces,
        ];
    }

    /** Filament of this color. Its name is made from its brand, material and color. */
    public function filament(?string $color = null): static
    {
        return $this->state(fn () => [
            'name' => null,
            'unit' => Unit::Grams,
            'filament_brand_id' => FilamentBrand::factory(),
            'filament_material_id' => FilamentMaterial::factory(),
            'color_name' => $color ?? fake()->colorName(),
        ]);
    }
}
