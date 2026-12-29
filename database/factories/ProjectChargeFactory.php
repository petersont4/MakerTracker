<?php

namespace Database\Factories;

use App\Models\Project;
use App\Models\ProjectCharge;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ProjectCharge>
 */
class ProjectChargeFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'project_id' => Project::factory(),
            'description' => fake()->words(2, true),
            'amount' => fake()->randomFloat(2, 1, 50),
        ];
    }
}
