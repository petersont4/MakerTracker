<?php

namespace Database\Factories;

use App\Models\Purchase;
use App\Models\Supply;
use App\Models\Tool;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Purchase>
 */
class PurchaseFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'supply_id' => Supply::factory(),
            'packages' => fake()->numberBetween(1, 100),
            'package_cost' => fake()->randomFloat(2, 1, 100),
            'store' => fake()->company(),
            'purchased_on' => fake()->dateTimeBetween('-2 years')->format('Y-m-d'),
        ];
    }

    /** A purchase is for a new supply, unless it gets another one or a tool. */
    public function forTool(Tool $tool): static
    {
        return $this->state(['supply_id' => null, 'tool_id' => $tool->id]);
    }
}
