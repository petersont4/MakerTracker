<?php

namespace Database\Factories;

use App\Models\FilamentBrand;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<FilamentBrand>
 */
class FilamentBrandFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->unique()->company(),
        ];
    }
}
