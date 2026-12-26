<?php

namespace Database\Seeders;

use App\Models\Location;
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
        $this->wallBoards();
        $this->shelving();
        $this->filamentRows();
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

    /** A board full of drawers, and one with tools on hooks. */
    private function wallBoards(): void
    {
        [$yellow, $green, $orange, $red, $white, $black] = ['#facc15', '#4ade80', '#f97316', '#b91c1c', '#ffffff', '#262626'];

        $drawers = Location::factory()->create(['name' => 'Drawer wall', 'color' => '#1d4ed8', 'grid_columns' => 24, 'grid_rows' => 18]);

        // Each row of drawers: the grid row it starts on, the width and height of its drawers, and their labels and colors.
        $rows = [
            [3, 4, 2, ['Resistors' => $green, 'Capacitors' => $green, 'LEDs' => $orange, 'Diodes' => $orange, 'Transistors' => $green, 'Buttons' => $white]],
            [5, 4, 2, ['ESP32' => $red, 'Arduino Nano' => $red, 'Sensors' => $white, 'Relays' => $green, 'Displays' => $green, 'Motors' => $orange]],
            [7, 6, 3, ['Power Supplies' => $green, 'USB Cables' => $yellow, 'Heat Shrink' => $red, 'Zip Ties' => $yellow]],
            [10, 4, 3, ['3 Pin JST Female' => $yellow, '3 Pin JST Male' => $yellow, 'Barrel Connectors' => $yellow, 'RJ45' => $yellow, 'Terminal Blocks' => $orange, 'Fuses' => $red]],
            [13, 8, 2, ['Dupont Connectors' => $yellow, 'Wire Ferrules' => $yellow, 'Spade Connectors' => $white]],
            [15, 6, 2, ['M2' => $black, 'M3' => $black, 'M4' => $black, 'M5' => $black]],
        ];

        foreach ($rows as [$row, $width, $height, $labels]) {
            $column = 1;

            foreach ($labels as $label => $color) {
                Location::factory()->for($drawers, 'parent')->drawer($row, $column, $width, $height)->create(['name' => $label, 'color' => $color]);
                $column += $width;
            }
        }

        foreach (['M2', 'M3', 'M4'] as $size) {
            $drawer = $drawers->children()->where('name', $size)->sole();
            $drawer->update(['grid_columns' => 4, 'grid_rows' => 3]);

            // The last spaces stay empty.
            foreach (['6 Flat Head', '16 Hex Socket Head', ' Nut', ' Flat Washer', '5 Flat Head', '12 Hex Socket Head', ' Threaded Insert', ' Lock Washer', '4 Flat Head', '8 Hex Socket Head'] as $index => $part) {
                Location::factory()->for($drawer, 'parent')->compartment(intdiv($index, 4) + 1, $index % 4 + 1)
                    ->create(['name' => $size.(is_numeric($part[0]) ? '*' : '').$part]);
            }
        }

        $tools = Location::factory()->create(['name' => 'Tool board', 'color' => '#1d4ed8', 'grid_columns' => 30, 'grid_rows' => 16]);

        foreach (['Hot Glue Gun' => [2, 3], 'Calipers' => [2, 9], 'Tape Measure' => [2, 15], 'Multimeter' => [2, 22], 'Pliers' => [9, 4], 'Wire Strippers' => [9, 10], 'Scissors' => [9, 16], 'Heat Gun' => [9, 23]] as $label => [$row, $column]) {
            Location::factory()->for($tools, 'parent')->hook($row, $column)->create(['name' => $label, 'color' => $orange, 'width' => 3, 'height' => 3]);
        }
    }

    private function shelving(): void
    {
        $units = [
            'Shelving 1' => ['Shelf 1' => ['Batteries', 'Cameras'], 'Shelf 2' => ['Wire Spools', 'Extension Cords'], 'Shelf 3' => ['Paint']],
            'Shelving 2' => ['Shelf 1' => ['Computer Tools', 'Power Adapters'], 'Shelf 2' => ['Craft Supplies'], 'Shelf 3' => []],
        ];

        foreach ($units as $unit => $shelves) {
            $shelving = Location::factory()->shelving()->create(['name' => $unit]);

            foreach ($shelves as $label => $bins) {
                $shelf = Location::factory()->for($shelving, 'parent')->shelf()->create(['name' => $label]);

                foreach ($bins as $bin) {
                    Location::factory()->for($shelf, 'parent')->bin()->create(['name' => $bin]);
                }
            }
        }
    }

    private function filamentRows(): void
    {
        foreach (['Filament Row 1', 'Filament Row 2'] as $name) {
            $row = Location::factory()->filamentRow()->create(['name' => $name]);

            foreach (range(1, 4) as $number) {
                Location::factory()->for($row, 'parent')->filamentSection()->create(['name' => "Section {$number}"]);
            }
        }
    }
}
