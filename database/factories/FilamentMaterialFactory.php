<?php

namespace Database\Factories;

use App\Models\FilamentMaterial;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<FilamentMaterial>
 */
class FilamentMaterialFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->unique()->bothify('???-##'),
        ];
    }
}
