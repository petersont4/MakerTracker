<?php

namespace Database\Factories;

use App\Models\Order;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Order>
 */
class OrderFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'store' => fake()->company(),
            'order_number' => fake()->unique()->numerify('######'),
            'ordered_on' => fake()->dateTimeBetween('-2 weeks')->format('Y-m-d'),
        ];
    }
}
