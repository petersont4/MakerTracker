<?php

namespace Database\Factories;

use App\Models\Payment;
use App\Models\PaymentMethod;
use App\Models\Project;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Payment>
 */
class PaymentFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'project_id' => Project::factory(),
            // The migration adds a few.
            'payment_method_id' => fn () => PaymentMethod::query()->orderBy('position')->first(),
            'amount' => fake()->randomFloat(2, 5, 200),
            'paid_on' => today(),
        ];
    }
}
