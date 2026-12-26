<?php

namespace Database\Factories;

use App\Enums\Unit;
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
}
