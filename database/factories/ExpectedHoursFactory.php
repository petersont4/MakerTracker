<?php

namespace Database\Factories;

use App\Models\ExpectedHours;
use App\Models\Project;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Labor, unless a printer is given.
 *
 * @extends Factory<ExpectedHours>
 */
class ExpectedHoursFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'project_id' => Project::factory(),
            'minutes' => fake()->numberBetween(10, 600),
        ];
    }
}
