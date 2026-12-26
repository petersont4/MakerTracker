<?php

namespace Database\Seeders;

use App\Enums\Unit;
use App\Models\Purchase;
use App\Models\Supply;
use App\Models\SupplyCategory;
use App\Models\Tool;
use App\Models\User;
use App\Support\Environment;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Made-up data for a test site. Each feature adds its own here, made with its factories.
 *
 * Load it with "php artisan app:reset-sample-data", which empties the database first.
 */
class SampleDataSeeder extends Seeder
{
    public function run(): void
    {
        if (! Environment::isForTesting()) {
            throw new RuntimeException('Sample data is only for test sites, where APP_ENV is dev.');
        }

        $this->accounts();
        $this->tools();
        $this->supplies();
    }

    /** Nobody can log in with these: their passwords are random. */
    private function accounts(): void
    {
        $samples = [
            'sample.alex' => ['name' => 'Alex Sample'],
            'sample.jordan' => ['name' => 'Jordan Sample', 'email' => null],
            'sample.casey' => ['name' => 'Casey Sample', 'is_active' => false],
        ];

        foreach ($samples as $username => $details) {
            // Accounts survive a reset, so these can be here already.
            if (User::query()->where('username', $username)->doesntExist()) {
                User::factory()->create(['username' => $username, 'password' => Str::random(40), ...$details]);
            }
        }
    }

    private function tools(): void
    {
        // Each purchase is a quantity, a cost, a store and how many days ago.
        $samples = [
            'Soldering iron' => [[1, 109.99, 'Sample Electronics', 410]],
            'Digital calipers' => [[1, 24.50, 'Sample Hardware', 230]],
            'Flush cutters' => [[2, 11.98, 'Sample Electronics', 410], [1, 6.49, 'Sample Hardware', 35]],
            'Resin 3D printer' => [[1, 289.00, 'Sample Printing', 150]],
            'Bench vise' => [[1, null, null, null]],
        ];

        foreach ($samples as $name => $purchases) {
            $tool = Tool::factory()->create([
                'name' => $name,
                'notes' => $name === 'Bench vise' ? 'Came with the workbench, so the purchase details are not known.' : null,
            ]);

            foreach ($purchases as $purchase) {
                Purchase::factory()->forTool($tool)->create($this->purchase(...$purchase));
            }
        }
    }

    private function supplies(): void
    {
        $samples = [
            'Circuit boards' => [
                'ESP32 development board' => [Unit::Pieces, [[3, 23.97, 'Sample Electronics', 300], [5, 32.50, 'Sample Online', 40]]],
            ],
            'Resistors' => [
                'Resistor 220 ohm' => [Unit::Pieces, [[100, 1.95, 'Sample Electronics', 300]]],
                'Resistor 10k ohm' => [Unit::Pieces, [[100, 1.95, 'Sample Electronics', 300], [500, 6.25, 'Sample Online', 40]]],
            ],
            'Wire' => [
                'Hookup wire 22 AWG, red' => [Unit::Feet, [[25, 5.75, 'Sample Electronics', 300], [100, 15.99, 'Sample Online', 90]]],
            ],
            'Filament' => [
                'PLA filament, black' => [Unit::Grams, [[1000, 19.99, 'Sample Printing', 200], [2000, 35.98, 'Sample Printing', 20]]],
            ],
            'Resin' => [
                'Standard resin, gray' => [Unit::Milliliters, [[1000, 31.00, 'Sample Printing', 150]]],
            ],
            'Screws and nuts' => [
                'M2 x 12 hex socket head screw' => [Unit::Pieces, [[200, 8.49, 'Sample Hardware', 230]]],
                'M2 nut' => [Unit::Pieces, [[250, null, null, null]]],
            ],
        ];

        foreach ($samples as $category => $supplies) {
            $category = SupplyCategory::factory()->create(['name' => $category]);

            foreach ($supplies as $name => [$unit, $purchases]) {
                $supply = Supply::factory()->for($category, 'category')->create(['name' => $name, 'unit' => $unit]);

                foreach ($purchases as $purchase) {
                    Purchase::factory()->for($supply)->create($this->purchase(...$purchase));
                }
            }
        }
    }

    /** @return array<string, mixed> */
    private function purchase(float $quantity, ?float $cost, ?string $store, ?int $daysAgo): array
    {
        return [
            'quantity' => $quantity,
            'cost' => $cost,
            'store' => $store,
            'purchased_on' => $daysAgo === null ? null : today()->subDays($daysAgo),
        ];
    }
}
