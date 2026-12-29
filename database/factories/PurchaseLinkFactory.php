<?php

namespace Database\Factories;

use App\Models\PurchaseLink;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Say which tool or supply it is of.
 *
 * @extends Factory<PurchaseLink>
 */
class PurchaseLinkFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'store' => 'Sample Online',
            'url' => 'https://example.com/item',
        ];
    }
}
