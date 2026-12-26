<?php

namespace Database\Factories;

use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Supply;
use App\Models\Tool;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<OrderItem>
 */
class OrderItemFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'order_id' => Order::factory(),
            'supply_id' => Supply::factory(),
            'packages' => fake()->numberBetween(1, 100),
            'package_cost' => fake()->randomFloat(2, 1, 100),
        ];
    }

    /** An item is a new supply, unless it gets another one or a tool. */
    public function forTool(Tool $tool): static
    {
        return $this->state(['supply_id' => null, 'tool_id' => $tool->id]);
    }
}
