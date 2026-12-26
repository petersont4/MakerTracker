<?php

namespace Database\Seeders;

use App\Enums\Unit;
use App\Models\PackageType;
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
        // Each purchase is how many, the cost of each, a store and how many days ago.
        $samples = [
            'Soldering iron' => [[1, 109.99, 'Sample Electronics', 410]],
            'Digital calipers' => [[1, 24.50, 'Sample Hardware', 230]],
            'Flush cutters' => [[2, 5.99, 'Sample Electronics', 410], [1, 6.49, 'Sample Hardware', 35]],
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
        // The unit, what it is bought in, and the purchases. Those end with how much is in each package.
        $samples = [
            'Circuit boards' => [
                'ESP32 development board' => [Unit::Pieces, null, [[3, 7.99, 'Sample Electronics', 300], [5, 6.50, 'Sample Online', 40]]],
            ],
            'Resistors' => [
                'Resistor 220 ohm' => [Unit::Pieces, 'pack', [[1, 1.95, 'Sample Electronics', 300, 100]]],
                'Resistor 10k ohm' => [Unit::Pieces, 'pack', [[1, 1.95, 'Sample Electronics', 300, 100], [1, 6.25, 'Sample Online', 40, 500]]],
            ],
            'Wire' => [
                'Hookup wire 22 AWG, red' => [Unit::Feet, 'spool', [[1, 5.75, 'Sample Electronics', 300, 25], [1, 15.99, 'Sample Online', 90, 100]]],
            ],
            'Filament' => [
                'PLA filament, black' => [Unit::Grams, 'spool', [[1, 19.99, 'Sample Printing', 200, 1000], [2, 17.99, 'Sample Printing', 20, 1000]]],
            ],
            'Resin' => [
                'Standard resin, gray' => [Unit::Milliliters, 'bottle', [[1, 31.00, 'Sample Printing', 150, 1000]]],
            ],
            'Screws and nuts' => [
                'M2 x 12 hex socket head screw' => [Unit::Pieces, 'pack', [[2, 4.25, 'Sample Hardware', 230, 100]]],
                'M2 nut' => [Unit::Pieces, null, [[250, null, null, null]]],
            ],
        ];

        foreach ($samples as $category => $supplies) {
            $category = SupplyCategory::factory()->create(['name' => $category]);

            foreach ($supplies as $name => [$unit, $package, $purchases]) {
                $supply = Supply::factory()->for($category, 'category')->create(['name' => $name, 'unit' => $unit, 'package_type_id' => PackageType::query()->where('name', $package)->value('id')]);

                foreach ($purchases as $purchase) {
                    Purchase::factory()->for($supply)->create($this->purchase(...$purchase));
                }
            }
        }
    }

    /** @return array<string, mixed> */
    private function purchase(int $packages, ?float $cost, ?string $store, ?int $daysAgo, int $size = 1): array
    {
        return [
            'packages' => $packages,
            'package_size' => $size,
            'package_cost' => $cost,
            'store' => $store,
            // Things bought at the same store on the same day came in one order.
            'order_number' => $daysAgo === null ? null : 'SAMPLE-'.(1000 + $daysAgo),
            'purchased_on' => $daysAgo === null ? null : today()->subDays($daysAgo),
        ];
    }
}
