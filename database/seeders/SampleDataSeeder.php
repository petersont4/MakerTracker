<?php

namespace Database\Seeders;

use App\Enums\Unit;
use App\Models\Attachment;
use App\Models\Customer;
use App\Models\ExpectedHours;
use App\Models\FilamentBrand;
use App\Models\FilamentMaterial;
use App\Models\Invoice;
use App\Models\Location;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\PackageType;
use App\Models\Payment;
use App\Models\Project;
use App\Models\ProjectCharge;
use App\Models\ProjectStatus;
use App\Models\Purchase;
use App\Models\SiteSetting;
use App\Models\Spool;
use App\Models\Supply;
use App\Models\SupplyCategory;
use App\Models\TimeEntry;
use App\Models\Tool;
use App\Models\User;
use App\Support\Environment;
use App\Support\ItemImage;
use Illuminate\Database\Eloquent\Collection;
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
        // New projects start with this labor rate and markup.
        SiteSetting::current()->fill([
            'labor_rate' => 25,
            'markup' => 20,
            'business_name' => 'Sample Makerspace',
            'business_address' => "12 Sample Street\nSampletown, NY 10000",
            'business_email' => 'makerspace@example.com',
            'business_phone' => '555-0100',
        ])->save();
        $this->projects();
        // The places come first, because the tools and supplies are kept in them.
        $this->wallBoards();
        $this->shelving();
        $this->filamentRows();
        $this->tools();
        $this->supplies();
        $this->filament();
        $this->orders();
        $this->projectSupplies();
        $this->projectHours();
        $this->completeProjects();
        $this->neededSupplies();
        $this->estimatesAndInvoices();
        $this->imagesAndFiles();
    }

    /** Simple drawings, and links to pages that don't exist. */
    private function imagesAndFiles(): void
    {
        // A color, and whether it is drawn as a spool.
        $drawings = [
            'ESP32 development board' => ['#1d4ed8', false],
            'Soldering iron' => ['#f97316', false],
            'Sample Filament PLA Black' => ['#262626', true],
            'Sample Filament PETG Orange' => ['#f97316', true],
            'Example Plastics PLA Blue' => ['#2563eb', true],
        ];

        foreach ($drawings as $name => [$color, $isSpool]) {
            $item = Supply::query()->firstWhere('name', $name) ?? Tool::query()->where('name', $name)->sole();
            $item->update(['image' => $this->drawing($color, $isSpool)]);
            $item->purchaseLinks()->create(['store' => $isSpool ? 'Sample Printing' : 'Sample Electronics', 'url' => 'https://example.com/'.Str::slug($name), 'position' => 1]);
        }

        $board = Supply::query()->where('name', 'ESP32 development board')->sole();
        $board->purchaseLinks()->create(['store' => 'Sample Online', 'url' => 'https://example.com/online/esp32', 'position' => 2]);
        Attachment::factory()->for($board)->create(['name' => 'Datasheet', 'url' => 'https://example.com/esp32-datasheet']);
        Attachment::factory()->for($board)->file("Sample notes about the pins of this board.\n")->create(['name' => 'Pins.txt']);
    }

    /** @return string Where the drawing is saved. */
    private function drawing(string $color, bool $isSpool): string
    {
        $image = imagecreatetruecolor(400, 400);
        imagefill($image, 0, 0, imagecolorallocate($image, 255, 255, 255));
        $main = imagecolorallocate($image, ...sscanf($color, '#%02x%02x%02x'));
        $gray = imagecolorallocate($image, 200, 200, 200);

        if ($isSpool) {
            imagefilledellipse($image, 200, 200, 360, 360, $main);
            imagefilledellipse($image, 200, 200, 160, 160, $gray);
        } else {
            imagefilledrectangle($image, 60, 110, 340, 290, $main);
            imagefilledrectangle($image, 150, 150, 250, 250, $gray);
        }

        return ItemImage::store($image);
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

        foreach (['Soldering Iron' => [2, 3], 'Calipers' => [2, 9], 'Tape Measure' => [2, 15], 'Multimeter' => [2, 22], 'Flush Cutters' => [9, 4], 'Wire Strippers' => [9, 10], 'Scissors' => [9, 16], 'Heat Gun' => [9, 23]] as $label => [$row, $column]) {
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

    private function tools(): void
    {
        // Each purchase is how many, the cost of each, a store and how many days ago.
        $samples = [
            'Soldering iron' => [[1, 109.99, 'Sample Electronics', 410]],
            'Digital calipers' => [[1, 24.50, 'Sample Hardware', 230]],
            'Flush cutters' => [[2, 5.99, 'Sample Electronics', 410], [1, 6.49, 'Sample Hardware', 35]],
            'Resin 3D printer' => [[1, 289.00, 'Sample Printing', 150]],
            'Filament 3D printer' => [[1, 399.00, 'Sample Printing', 200]],
            'Bench vise' => [[1, null, null, null]],
        ];

        $printers = ['Resin 3D printer' => 1.50, 'Filament 3D printer' => 0.75];

        // The printers and the vise are on the workbench, which isn't a place yet.
        $places = [
            'Soldering iron' => ['Tool board > Soldering Iron'],
            'Digital calipers' => ['Tool board > Calipers'],
            'Flush cutters' => ['Tool board > Flush Cutters', 'Shelving 2 > Shelf 1 > Computer Tools'],
        ];

        foreach ($samples as $name => $purchases) {
            $tool = Tool::factory()->create([
                'name' => $name,
                'is_printer' => isset($printers[$name]),
                'hourly_rate' => $printers[$name] ?? null,
                'notes' => $name === 'Bench vise' ? 'Came with the workbench, so the purchase details are not known.' : null,
            ]);

            $tool->locations()->attach($this->places($places[$name] ?? []));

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
            'Resin' => [
                'Standard resin, gray' => [Unit::Milliliters, 'bottle', [[1, 31.00, 'Sample Printing', 150, 1000]]],
            ],
            'Screws and nuts' => [
                'M2 x 12 hex socket head screw' => [Unit::Pieces, 'pack', [[2, 4.25, 'Sample Hardware', 230, 100]]],
                'M2 nut' => [Unit::Pieces, null, [[250, null, null, null]]],
            ],
        ];

        $places = [
            'ESP32 development board' => ['Drawer wall > ESP32', 'Drawer wall > Arduino Nano'],
            'Resistor 220 ohm' => ['Drawer wall > Resistors'],
            'Resistor 10k ohm' => ['Drawer wall > Resistors'],
            'Hookup wire 22 AWG, red' => ['Shelving 1 > Shelf 2 > Wire Spools'],
            'Standard resin, gray' => ['Shelving 2 > Shelf 2 > Craft Supplies'],
            'M2 x 12 hex socket head screw' => ['Drawer wall > M2 > M2*12 Hex Socket Head'],
            'M2 nut' => ['Drawer wall > M2 > M2 Nut', 'Drawer wall > M5'],
        ];

        foreach ($samples as $category => $supplies) {
            $category = SupplyCategory::factory()->create(['name' => $category]);

            foreach ($supplies as $name => [$unit, $package, $purchases]) {
                $supply = Supply::factory()->for($category, 'category')->create(['name' => $name, 'unit' => $unit, 'package_type_id' => PackageType::query()->where('name', $package)->value('id')]);

                if ($supply->hasSpools()) {
                    $supply->update(['usual_location_id' => $this->places($places[$name])->sole()->id]);
                } else {
                    $supply->locations()->attach($this->places($places[$name] ?? []));
                }

                foreach ($purchases as $purchase) {
                    Purchase::factory()->for($supply)->create($this->purchase(...$purchase));
                }
            }
        }

        $this->stock();
    }

    /** What was bought is in stock already. This divides it over the locations, and uses some of it up. */
    private function stock(): void
    {
        $counts = [
            'ESP32 development board' => ['Drawer wall > ESP32' => 5, 'Drawer wall > Arduino Nano' => 2],
            'M2 nut' => ['Drawer wall > M2 > M2 Nut' => 150, 'Drawer wall > M5' => 100],
        ];

        foreach ($counts as $name => $places) {
            $supply = Supply::query()->where('name', $name)->sole();

            foreach ($places as $place => $quantity) {
                $supply->countStock($quantity, $this->places([$place])->sole()->id);
            }
        }

        // The rest of the ESP32 boards doesn't have a location yet.
        Supply::query()->where('name', 'ESP32 development board')->sole()->shrink(1, null, 'Broken');

        $screws = Supply::query()->where('name', 'M2 x 12 hex socket head screw')->sole();
        $screws->shrink(120, $screws->onlyLocationId(), 'Lost');

        // Each roll and bottle is tracked on its own.
        $wire = Supply::query()->where('name', 'Hookup wire 22 AWG, red')->sole();
        $wire->useFromSpool($wire->spools()->orderBy('id')->first(), 6.5, project: Project::query()->where('name', 'Desk lamp with dimmer')->sole());
        $resin = Supply::query()->where('name', 'Standard resin, gray')->sole();
        $resin->useFromSpool($resin->spools()->sole(), 350, project: Project::query()->where('name', 'Replacement drawer handles')->sole());

        foreach (['M2 x 12 hex socket head screw' => 100, 'Resistor 220 ohm' => 50, 'ESP32 development board' => 3] as $name => $minimum) {
            Supply::query()->where('name', $name)->update(['minimum_stock' => $minimum]);
        }
    }

    /** Two brands, with spools that are new, partly used and empty. */
    private function filament(): void
    {
        $category = SupplyCategory::factory()->create(['name' => 'Filament']);

        // What the empty spools of each brand weigh.
        $brands = [
            'Sample Filament' => ['Cardboard' => 140, 'Plastic' => 230],
            'Example Plastics' => ['Plastic' => 210],
        ];

        foreach ($brands as $name => $emptySpools) {
            $brand = FilamentBrand::factory()->create(['name' => $name]);

            foreach ($emptySpools as $type => $weight) {
                $brand->emptySpools()->create(['name' => $type, 'weight' => $weight]);
            }
        }

        // The brand, material, color, minimum stock and purchases, each with its location.
        $samples = [
            ['Sample Filament', 'PLA', 'Black', '#262626', 1000, [[1, 19.99, 'Sample Printing', 200, 'Filament Row 1 > Section 1'], [2, 17.99, 'Sample Printing', 20, 'Filament Row 1 > Section 1']]],
            ['Sample Filament', 'PLA', 'White', '#ffffff', null, [[1, 17.99, 'Sample Printing', 20, 'Filament Row 1 > Section 2']]],
            ['Sample Filament', 'PETG', 'Orange', '#f97316', 500, [[1, 21.99, 'Sample Printing', 90, 'Filament Row 1 > Section 3']]],
            ['Example Plastics', 'PLA', 'Blue', '#2563eb', null, [[1, 24.50, 'Sample Online', 40, 'Filament Row 2 > Section 1'], [1, 29.00, 'Sample Printing', 20, 'Filament Row 2 > Section 1']]],
            ['Example Plastics', 'TPU', 'Red', '#dc2626', null, [[1, null, null, null, null]]],
        ];

        foreach ($samples as [$brand, $material, $color, $hex, $minimum, $purchases]) {
            $supply = Supply::factory()->filament($color)->for($category, 'category')->create([
                'filament_brand_id' => FilamentBrand::query()->where('name', $brand)->sole()->id,
                'filament_material_id' => FilamentMaterial::query()->where('name', $material)->sole()->id,
                'color_hex' => $hex,
                'minimum_stock' => $minimum,
            ]);

            foreach ($purchases as [$spools, $cost, $store, $daysAgo, $place]) {
                $purchase = Purchase::factory()->for($supply)->create($this->purchase($spools, $cost, $store, $daysAgo, 1000));
                $supply->placePurchase($purchase, $place === null ? null : $this->places([$place])->sole()->id);
            }
        }

        $spoolOf = fn (string $name): Spool => Supply::query()->where('name', $name)->sole()->spools()->orderBy('id')->first();

        $project = fn (string $name): Project => Project::query()->where('name', $name)->sole();

        // The oldest black one was used up, and the orange one is almost empty.
        $black = $spoolOf('Sample Filament PLA Black');
        $black->supply->useFromSpool($black, 640, 'Sides', $project('Filament dry box'));
        $black->supply->useFromSpool($black, 335.5, 'Lamp shade', $project('Desk lamp with dimmer'));
        $black->supply->finishSpool($black, 'Tangled');

        $orange = $spoolOf('Sample Filament PETG Orange');
        $orange->supply->useFromSpool($orange, 710, 'Letters', $project('Counter sign with lights'));
        $orange->supply->weighSpool($orange, 415, $orange->supply->filamentBrand->emptySpools()->where('name', 'Cardboard')->sole(), 'Failed print');

        $blue = $spoolOf('Example Plastics PLA Blue');
        $blue->supply->useFromSpool($blue, 128.4, 'Case', $project('Plant watering controller'));
    }

    /** One that is late, one that arrived in part, and one that is done. */
    private function orders(): void
    {
        $supply = fn (string $name) => Supply::query()->where('name', $name)->sole()->id;

        $late = Order::factory()->create(['store' => 'Sample Online', 'order_number' => 'SAMPLE-2001', 'ordered_on' => today()->subDays(12), 'expected_on' => today()->subDays(3), 'tracking' => 'https://example.com/track/2001', 'shipping' => 4.99, 'tax' => 2.10]);
        OrderItem::factory()->for($late)->create(['supply_id' => $supply('M2 x 12 hex socket head screw'), 'packages' => 3, 'package_size' => 100, 'package_cost' => 4.10]);
        OrderItem::factory()->for($late)->forTool(Tool::factory()->create(['name' => 'Desoldering pump']))->create(['packages' => 1, 'package_cost' => 12.00]);

        $partly = Order::factory()->create(['store' => 'Sample Printing', 'order_number' => 'SAMPLE-2002', 'ordered_on' => today()->subDays(5), 'expected_on' => today()->addDays(4), 'tracking' => 'SAMPLE123456789', 'shipping' => 6.00]);
        $filament = OrderItem::factory()->for($partly)->create(['supply_id' => $supply('Sample Filament PLA Black'), 'packages' => 3, 'package_size' => 1000, 'package_cost' => 18.50]);
        OrderItem::factory()->for($partly)->create(['supply_id' => $supply('Standard resin, gray'), 'packages' => 2, 'package_size' => 1000, 'package_cost' => 29.00]);
        $partly->receive([['order_item_id' => $filament->id, 'packages' => 1, 'location_id' => $this->places(['Filament Row 2 > Section 1'])->sole()->id]]);

        $done = Order::factory()->create(['store' => 'Sample Electronics', 'order_number' => 'SAMPLE-2003', 'ordered_on' => today()->subDays(14), 'expected_on' => today()->subDays(9), 'shipping' => 3.50, 'tax' => 1.80]);
        $boards = OrderItem::factory()->for($done)->create(['supply_id' => $supply('ESP32 development board'), 'packages' => 4, 'package_cost' => 6.25]);
        $done->receive([['order_item_id' => $boards->id, 'packages' => 3, 'location_id' => $this->places(['Drawer wall > ESP32'])->sole()->id]]);
        $boards->refresh()->cancel(1, 'Arrived broken');
    }

    private function projects(): void
    {
        // The projects of each customer. The ones without a customer are for the makerspace itself.
        $samples = [
            'Riley Sample' => ['Desk lamp with dimmer', 'Replacement drawer handles'],
            'Morgan Sample' => ['Plant watering controller'],
            'Sample Coffee Shop' => ['Counter sign with lights'],
            '' => ['Filament dry box', 'Drawer labels'],
        ];

        foreach ($samples as $name => $projects) {
            $customer = $name === '' ? null : Customer::factory()->create(['name' => $name]);

            foreach ($projects as $project) {
                Project::factory()->for(ProjectStatus::query()->where('name', 'In progress')->sole(), 'status')->create([
                    'name' => $project,
                    'customer_id' => $customer?->id,
                    'notes' => $project === 'Counter sign with lights' ? 'Waiting for the logo.' : null,
                ]);
            }
        }
    }

    /** What the projects used, besides the filament, wire and resin that they used already. */
    private function projectSupplies(): void
    {
        $supply = fn (string $name): Supply => Supply::query()->where('name', $name)->sole();
        $project = fn (string $name): Project => Project::query()->where('name', $name)->sole();
        $boards = $this->places(['Drawer wall > ESP32'])->sole()->id;

        $lamp = $project('Desk lamp with dimmer');
        $supply('ESP32 development board')->useStock(1, $boards, $lamp);
        $resistors = $supply('Resistor 10k ohm');
        $resistors->useStock(4, $resistors->onlyLocationId(), $lamp, reason: 'Dimmer');

        // This one costs as much as the cheaper boards, and the cost of the nuts isn't known.
        $dryBox = $project('Filament dry box');
        $board = $supply('ESP32 development board');
        $board->useStock(1, $boards, $dryBox, $board->purchases()->where('package_cost', 6.50)->sole());
        $supply('M2 nut')->useStock(8, $this->places(['Drawer wall > M2 > M2 Nut'])->sole()->id, $dryBox);

        $lamp->tools()->attach(Tool::query()->whereIn('name', ['Soldering iron', 'Flush cutters'])->pluck('id'));
        $dryBox->tools()->attach(Tool::query()->whereIn('name', ['Soldering iron', 'Digital calipers'])->pluck('id'));
        $project('Replacement drawer handles')->tools()->attach(Tool::query()->where('name', 'Resin 3D printer')->sole()->id);
    }

    /** Labor, and how long the printers ran: the project, printer, hours, minutes and what it was for. */
    private function projectHours(): void
    {
        $samples = [
            ['Desk lamp with dimmer', null, 2, 30, 'Wiring'],
            ['Desk lamp with dimmer', null, 0, 45, 'Assembly'],
            ['Desk lamp with dimmer', 'Filament 3D printer', 11, 20, 'Lamp shade'],
            ['Filament dry box', 'Filament 3D printer', 21, 5, 'Sides'],
            ['Counter sign with lights', null, 1, 0, 'Design'],
            ['Counter sign with lights', 'Filament 3D printer', 23, 40, 'Letters'],
            ['Replacement drawer handles', null, 1, 15, 'Sanding'],
            ['Replacement drawer handles', 'Resin 3D printer', 6, 10, null],
        ];

        foreach ($samples as $index => [$project, $printer, $hours, $minutes, $note]) {
            $factory = TimeEntry::factory()->for(Project::query()->where('name', $project)->sole());

            if ($printer !== null) {
                $factory = $factory->forPrinter(Tool::query()->where('name', $printer)->sole());
            }

            $factory->create(['minutes' => $hours * 60 + $minutes, 'worked_on' => today()->subDays(10 - $index), 'note' => $note]);
        }
    }

    /** The last step for these, because nothing can be added to a complete project. */
    private function completeProjects(): void
    {
        $project = fn (string $name): Project => Project::query()->where('name', $name)->sole();

        foreach (['Replacement drawer handles' => 'Complete', 'Drawer labels' => 'Complete', 'Plant watering controller' => 'Planned', 'Counter sign with lights' => 'On hold'] as $name => $status) {
            $project($name)->update(['project_status_id' => ProjectStatus::query()->where('name', $status)->sole()->id]);
        }
    }

    /** What two projects still need: some is in stock, some is on order, and the rest is on their order lists. */
    private function neededSupplies(): void
    {
        $needs = [
            'Plant watering controller' => ['ESP32 development board' => 2, 'Resistor 220 ohm' => 6],
            'Counter sign with lights' => ['ESP32 development board' => 10, 'Sample Filament PETG Orange' => 600, 'Hookup wire 22 AWG, red' => 150],
        ];

        foreach ($needs as $project => $supplies) {
            foreach ($supplies as $supply => $quantity) {
                Supply::query()->where('name', $supply)->sole()->addNeeded(Project::query()->where('name', $project)->sole(), $quantity);
            }
        }

        $wire = Supply::query()->where('name', 'Hookup wire 22 AWG, red')->sole();
        $order = Order::factory()->create(['store' => 'Sample Online', 'order_number' => 'SAMPLE-2004', 'ordered_on' => today()->subDay(), 'expected_on' => today()->addDays(6)]);
        OrderItem::factory()->for($order)->create(['supply_id' => $wire->id, 'packages' => 1, 'package_size' => 100, 'package_cost' => 15.99])
            ->orderFor($wire->neededSupplies()->pluck('id')->all());
    }

    /** Hours for two estimates, a deposit, and an invoice that was partly paid. */
    private function estimatesAndInvoices(): void
    {
        $project = fn (string $name): Project => Project::query()->where('name', $name)->sole();
        $printer = Tool::query()->where('name', 'Filament 3D printer')->sole();

        foreach (['Plant watering controller' => [4, 9], 'Counter sign with lights' => [6, 30]] as $name => [$labor, $printing]) {
            ExpectedHours::factory()->for($project($name))->create(['minutes' => $labor * 60]);
            ExpectedHours::factory()->for($project($name))->create(['tool_id' => $printer->id, 'minutes' => $printing * 60]);
        }

        ProjectCharge::factory()->for($project('Counter sign with lights'))->create(['description' => 'Delivery', 'amount' => 15]);
        Payment::factory()->for($project('Counter sign with lights'))->create(['amount' => 50, 'paid_on' => today()->subDays(3), 'note' => 'Deposit']);

        $handles = $project('Replacement drawer handles');
        ProjectCharge::factory()->for($handles)->create(['description' => 'Shipping', 'amount' => 8.50]);
        ProjectCharge::factory()->for($handles)->create(['description' => 'Discount', 'amount' => -5]);
        Payment::factory()->for($handles)->create(['amount' => 20, 'paid_on' => today()->subDay()]);
        Invoice::createFor($handles, today()->subDays(2), today()->addDays(28));
    }

    /**
     * The places with these full names.
     *
     * @param  list<string>  $fullNames
     */
    private function places(array $fullNames): Collection
    {
        return Location::all()->filter(fn (Location $location) => in_array($location->fullName(), $fullNames, true));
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
