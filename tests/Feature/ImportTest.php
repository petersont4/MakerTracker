<?php

namespace Tests\Feature;

use App\Enums\ImportStatus;
use App\Enums\LocationType;
use App\Enums\Unit;
use App\Exceptions\UnreadableFile;
use App\Filament\Pages\ImportFile;
use App\Filament\Pages\LocationMap;
use App\Filament\Resources\Locations\Pages\ViewLocation;
use App\Imports\ExcelFile;
use App\Models\Import;
use App\Models\Location;
use App\Models\NeededSupply;
use App\Models\Order;
use App\Models\PackageType;
use App\Models\Project;
use App\Models\ProjectStatus;
use App\Models\Purchase;
use App\Models\Supply;
use App\Models\SupplyCategory;
use App\Models\Tool;
use App\Models\User;
use DateTimeImmutable;
use Filament\Actions\EditAction;
use Filament\Actions\Testing\TestAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Livewire\Livewire;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Writer\XLSX\Writer;
use Tests\TestCase;

class ImportTest extends TestCase
{
    use RefreshDatabase;

    private const INVENTORY = ['Item', 'Location', 'QTY', 'Details', 'Category', 'Unit'];

    private const RECEIPTS = ['Store', 'Order number', 'Date', 'Item', 'QTY', 'Cost', 'Shipping', 'Tax', 'Unit', 'Package type', 'Size', 'Type'];

    private User $user;

    /** @var list<string> */
    private array $files = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = User::factory()->create();
        $this->actingAs($this->user);
    }

    protected function tearDown(): void
    {
        array_map(unlink(...), $this->files);

        parent::tearDown();
    }

    /** @param  list<list<mixed>>  $rows */
    private function excel(array $rows): string
    {
        $path = tempnam(sys_get_temp_dir(), 'import').'.xlsx';
        $this->files[] = $path;
        $writer = new Writer;
        $writer->openToFile($path);

        foreach ($rows as $row) {
            $writer->addRow(Row::fromValues($row));
        }

        $writer->close();

        return $path;
    }

    /** @param  list<mixed>  ...$rows */
    private function inventory(array ...$rows): Import
    {
        return Import::start(ExcelFile::read($this->excel([self::INVENTORY, ...$rows])), 'inventory.xlsx', $this->user);
    }

    /** @param  list<mixed>  ...$rows */
    private function receipts(array ...$rows): Import
    {
        return Import::start(ExcelFile::read($this->excel([self::RECEIPTS, ...$rows])), 'receipts.xlsx', $this->user);
    }

    /** @return list<?string> */
    private function problems(Import $import): array
    {
        return $import->preview()->lines->map->problem->values()->all();
    }

    private function location(string $name): Location
    {
        return Location::query()->with('parent.parent')->get()->sole(fn (Location $location) => $location->fullName() === $name);
    }

    // Reading files

    public function test_the_first_sheet_with_the_right_columns_is_read(): void
    {
        $file = ExcelFile::read($this->excel([['My things'], [], ['qty', 'Item ', 'LOCATION', 'Color'], [], [2, '  M2   nut ', 'Bin', 'Red']]));

        $this->assertSame([5 => ['item' => 'M2 nut', 'quantity' => 2, 'location' => 'Bin']], $file->rows);
        $this->assertSame(['Color'], $file->skippedColumns);
    }

    public function test_a_file_without_the_columns_is_refused(): void
    {
        $this->expectException(UnreadableFile::class);
        $this->expectExceptionMessage('The columns weren\'t found');

        ExcelFile::read($this->excel([['Item', 'Color'], ['M2 nut', 'Red']]));
    }

    public function test_something_that_is_no_excel_file_is_refused(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'import');
        $this->files[] = $path;
        file_put_contents($path, 'Not a spreadsheet');

        $this->expectException(UnreadableFile::class);
        ExcelFile::read($path);
    }

    // Inventory

    public function test_an_inventory_adds_items_locations_and_categories(): void
    {
        $import = $this->inventory(
            ['M2 nut', 'Drawer wall > M2 > M2 Nut', 40, 'Silver', 'Screws and nuts', null],
            ['ESP32 board', 'Drawer wall > ESP32', 3, null, 'Circuit boards', null],
            ['Hookup wire', 'Shelving 1 > Shelf 2 > Wire', 12.5, null, 'Wire', 'ft'],
            ['Tape', null, 1, null, null, null],
        );

        $this->assertSame(['Drawer wall', 'Drawer wall > ESP32', 'Drawer wall > M2', 'Drawer wall > M2 > M2 Nut', 'Shelving 1', 'Shelving 1 > Shelf 2', 'Shelving 1 > Shelf 2 > Wire'], $import->preview()->newLocations()->all());
        $this->assertSame(0, Supply::query()->count() + Location::query()->count() + SupplyCategory::query()->count());

        $this->assertSame(4, $import->run());

        $nut = Supply::query()->firstWhere('name', 'M2 nut');
        $this->assertSame(40.0, $nut->stockAt($this->location('Drawer wall > M2 > M2 Nut')->id));
        $this->assertSame('Screws and nuts', $nut->category->name);
        $this->assertNull($nut->purchases()->sole()->package_cost);
        $this->assertNull($nut->notes);
        $this->assertNull($nut->nextUnitCost());

        $this->assertSame(LocationType::Board, $this->location('Drawer wall')->type);
        $this->assertSame(LocationType::Drawer, $this->location('Drawer wall > M2')->type);
        $this->assertSame(LocationType::Compartment, $this->location('Drawer wall > M2 > M2 Nut')->type);
        $this->assertSame(LocationType::Bin, $this->location('Shelving 1 > Shelf 2 > Wire')->type);

        $wire = Supply::query()->firstWhere('name', 'Hookup wire');
        $this->assertSame(Unit::Feet, $wire->unit);
        $this->assertSame(12.5, $wire->spools()->sole()->left());
        $this->assertSame($this->location('Shelving 1 > Shelf 2 > Wire')->id, $wire->spools()->sole()->location_id);

        $this->assertSame(1.0, Supply::query()->firstWhere('name', 'Tape')->stockAt(null));
        $this->assertSame(0, $import->rows()->count());
        $this->assertSame(0, $import->run());
        $this->assertSame(4, Purchase::query()->count());
    }

    public function test_the_quantity_is_added_to_an_item_with_the_same_name(): void
    {
        $bin = Location::factory()->bin()->create(['name' => 'Bin']);
        $other = Location::factory()->for($bin->parent, 'parent')->bin()->create(['name' => 'Other']);
        $supply = Supply::factory()->create(['name' => 'M2 Nut', 'supply_category_id' => SupplyCategory::factory()->create(['name' => 'Nuts'])->id]);
        $supply->locations()->attach($bin);
        Purchase::factory()->for($supply)->create(['packages' => 10, 'package_size' => 1, 'package_cost' => 0.05]);

        $import = $this->inventory(
            ['m2 nut', $bin->fullName(), 5, null, 'Screws', null],
            ['M2 nut', mb_strtoupper($bin->fullName()), 2, null, null, null],
            ['M2 nut', $other->fullName(), 4, null, null, null],
        );
        $lines = $import->preview()->lines->values();

        $this->assertSame([[10.0, 15.0], [15.0, 17.0], [0.0, 4.0]], $lines->map(fn ($line) => [$line->before, $line->after])->all());
        $this->assertSame(['Nuts', 'Nuts', 'Nuts'], $lines->map->category->all());
        $this->assertTrue($lines->every(fn ($line) => $line->status() === ImportStatus::Existing && ! $line->isNewLocation));

        $import->run();

        $supply->refresh();
        $this->assertSame([17.0, 4.0], [$supply->stockAt($bin->id), $supply->stockAt($other->id)]);
        $this->assertSame('Nuts', $supply->category->name);
        $this->assertSame(1, Supply::query()->count());
        $this->assertSame(4, Location::query()->count());
    }

    public function test_a_new_item_in_two_rows_is_added_once(): void
    {
        $this->inventory(['LED', 'Wall > Red', 5, null, 'LEDs', null], ['led', 'Wall > RED', 5, null, 'leds', null], ['LED', 'Wall > Blue', 1, null, null, null])->run();

        $this->assertSame(11.0, Supply::query()->sole()->totalStock());
        $this->assertSame(10.0, Supply::query()->sole()->stockAt($this->location('Wall > Red')->id));
        $this->assertSame(1, SupplyCategory::query()->count());
        $this->assertSame(3, Location::query()->count());
    }

    public function test_rows_with_a_problem_say_why_and_are_left_out(): void
    {
        Supply::factory()->create(['name' => 'Wire', 'unit' => Unit::Meters]);
        $import = $this->inventory(
            [null, 'Wall', 1, null, null, null],
            ['A', 'Wall', null, null, null, null],
            ['B', 'Wall', 'a few', null, null, null],
            ['C', 'Wall', -1, null, null, null],
            ['D', 'Wall', 1.5, null, null, null],
            ['E', 'Wall', 1, null, null, 'miles'],
            ['Wire', 'Wall', 1, null, null, 'Feet'],
            ['F', 'Wall > 1 > 2 > 3', 1, null, null, null],
            ['G', 'Wall > > 2', 1, null, null, null],
            ['H', 'Wall', '1,200', null, null, 'pcs'],
        );

        $this->assertSame([
            'No item', 'No quantity', 'Quantity "a few" can\'t be used', 'The quantity is below 0', 'Pieces need a whole number',
            'Unknown unit "miles"', 'MakerTracker has this item in meters', 'There can\'t be a location inside 2', 'Part of the location is empty', null,
        ], $this->problems($import));

        $this->assertSame(1, $import->run());
        $this->assertSame(1200.0, Supply::query()->firstWhere('name', 'H')->totalStock());
    }

    public function test_two_drawers_with_the_same_label_need_a_position(): void
    {
        $board = Location::factory()->create(['name' => 'Wall']);
        Location::factory()->for($board, 'parent')->drawer(1, 1)->create(['name' => 'LEDs']);
        $second = Location::factory()->for($board, 'parent')->drawer(5, 1)->create(['name' => 'LEDs']);

        $import = $this->inventory(['LED', 'Wall > LEDs', 1, null, null, null], ['LED', 'Wall > LEDs (Row 5, Column 1)', 1, null, null, null]);

        $this->assertSame(['There are 2 locations called LEDs. Add the position, such as Wall > LEDs (Row 1, Column 1)', null], $this->problems($import));
        $import->run();
        $this->assertSame(1.0, Supply::query()->sole()->stockAt($second->id));
    }

    public function test_an_item_without_stock_only_gets_its_location(): void
    {
        $this->inventory(['LED', 'Wall > LEDs', 0, null, null, null])->run();

        $this->assertSame(0.0, Supply::query()->sole()->totalStock());
        $this->assertSame(['Wall > LEDs'], Supply::query()->sole()->locationNames()->all());
        $this->assertSame(0, Purchase::query()->count());
    }

    public function test_it_warns_when_the_same_rows_were_imported_before(): void
    {
        $row = ['LED', 'Wall', 1, 'Red', 'LEDs', null];
        $first = $this->inventory($row);
        $this->assertSame([], $first->preview()->warnings());
        $first->run();

        $this->assertStringContainsString('already imported on', $this->inventory(['LED', 'Wall', 1, 'Red', 'Other', null])->preview()->warnings()[0]);
        $this->assertSame([], $this->inventory(['LED', 'Wall', 2, 'Red', 'LEDs', null])->preview()->warnings());
    }

    // Receipts

    public function test_receipts_become_orders(): void
    {
        $nut = Supply::factory()->create(['name' => 'M2 nut']);
        $import = $this->receipts(
            ['Sample Shop', 1234, new DateTimeImmutable('2026-12-20'), 'm2 nut', 50, '$0.10', 5, 1.5, null, null, null, null],
            [null, null, null, 'Calipers', 1, 20, null, null, null, null, null, 'Tool'],
            ['Other Shop', 'A-1', '12/21/2026', 'Red wire', 2, 15, null, null, 'ft', 'Spool', 100, null],
            ['Other Shop', 'A-1', '12/21/2026', 'Bag of LEDs', 2, 5, null, null, null, null, 100, null],
        );

        $this->assertSame([null, null, null, null], $this->problems($import));
        $this->assertSame([31.5, 40.0], $import->preview()->orders()->pluck('total')->all());
        $import->run();

        [$first, $second] = Order::query()->orderBy('id')->get()->all();
        $this->assertSame(['Sample Shop', '1234', '2026-12-20', 5.0, 1.5], [$first->store, $first->order_number, $first->ordered_on->format('Y-m-d'), $first->shipping, $first->tax]);
        $this->assertTrue($first->isOpen());
        $this->assertSame([$nut->id, null], $first->items()->orderBy('id')->pluck('supply_id')->all());
        $this->assertSame('Calipers', Tool::query()->sole()->name);

        [$wire, $leds] = $second->items()->orderBy('id')->get()->all();
        $this->assertSame([2.0, 100.0, 15.0], [$wire->packages, $wire->package_size, $wire->package_cost]);
        $this->assertSame('spool', $wire->supply->packageType->name);
        // Without a package type these are 200 pieces.
        $this->assertSame([200.0, 1.0, 0.05], [$leds->packages, $leds->package_size, $leds->package_cost]);
        $this->assertSame(0, Purchase::query()->count());
    }

    public function test_an_existing_item_uses_its_usual_package(): void
    {
        $supply = Supply::factory()->create(['name' => 'Resistor', 'package_type_id' => PackageType::query()->where('name', 'pack')->value('id')]);
        $row = ['Shop', '1', '2026-12-20', 'Resistor', 2, 4, null, null, null, null, null, null];

        $this->assertSame(['The size of one pack is missing'], $this->problems($this->receipts($row)));

        Purchase::factory()->for($supply)->create(['packages' => 1, 'package_size' => 100]);
        $import = $this->receipts($row);
        $this->assertSame([null], $this->problems($import));
        $import->run();
        $this->assertSame('2 packs of 100 pcs', Order::query()->sole()->items->sole()->describe(2));
    }

    public function test_receipts_with_a_problem(): void
    {
        $row = fn (array $changes) => array_values([...['store' => 'Shop', 'number' => null, 'date' => '2026-12-20', 'item' => 'LED', 'quantity' => 1, 'cost' => 1, 'shipping' => null, 'tax' => null, null, null, null, null], ...$changes]);
        $import = $this->receipts(
            $row(['number' => 1, 'store' => null]),
            $row(['number' => 2, 'date' => null]),
            $row(['number' => 3, 'date' => '2026-02-30']),
            $row(['number' => 4, 'date' => today()->addDays(2)->format('Y-m-d')]),
            $row(['number' => 5, 'cost' => 'free']),
            $row(['number' => 6, 'shipping' => 1]),
            $row(['number' => 6, 'shipping' => 2]),
            $row(['number' => 7, 'quantity' => 0]),
            $row(['number' => 8, 'cost' => null]),
        );

        $this->assertSame([
            'No store', 'No date', 'Date "2026-02-30" can\'t be used', 'The date is in the future', 'Cost "free" can\'t be used',
            'This order has more than one shipping', 'This order has more than one shipping', 'The quantity has to be more than 0', null,
        ], $this->problems($import));
        $this->assertTrue($import->preview()->orders()->sole()['has_unknown_cost']);
    }

    public function test_it_warns_about_an_order_number_that_is_already_there(): void
    {
        Order::factory()->create(['order_number' => '1234']);

        $import = $this->receipts(['Shop', 1234, '2026-12-20', 'LED', 1, 1, null, null, null, null, null, null], ['Shop', 5, '2026-12-20', 'LED', 1, 1, null, null, null, null, null, null]);

        $this->assertSame(['Order number 1234 is already in MakerTracker.'], $import->preview()->warnings());
    }

    public function test_what_a_project_needs_comes_off_its_order_list(): void
    {
        $project = Project::factory()->for(ProjectStatus::query()->where('name', 'In progress')->sole(), 'status')->create();
        $supply = Supply::factory()->create(['name' => 'LED']);
        $supply->setNeeded($project, 8);
        $needed = NeededSupply::query()->sole();
        $this->assertSame(8.0, $needed->to_order);

        $this->receipts(['Shop', 1, '2026-12-20', 'LED', 8, 1, null, null, null, null, null, null])->run();

        $this->assertSame(0.0, $needed->fresh()->to_order);
    }

    // The page

    public function test_the_page_uploads_previews_and_imports(): void
    {
        $path = $this->excel([self::INVENTORY, ['LED', 'Workbench > LEDs', 5, 'Red', 'LEDs', null], ['Tape', 'Workbench', 1, null, null, null]]);

        Livewire::test(ImportFile::class)
            ->assertSee('Preview')
            ->fillForm(['file' => UploadedFile::fake()->createWithContent('mine.xlsx', file_get_contents($path))])
            ->call('readFile')
            ->assertHasNoErrors()
            ->assertRedirect(ImportFile::getUrl());

        $rows = Import::query()->sole()->rows;
        $page = Livewire::test(ImportFile::class)
            ->assertSee(['mine.xlsx', 'Skipped column: Details', 'New locations (2)', '0 → 5 pcs', 'Import 2 rows'])
            ->assertCanSeeTableRecords($rows)
            ->searchTable('Workbench > LEDs')
            ->assertCanSeeTableRecords([$rows[0]])
            ->assertCanNotSeeTableRecords([$rows[1]])
            ->searchTable()
            ->callAction(TestAction::make('skip')->table($rows[1]))
            ->assertSee('Import 1 row')
            ->filterTable('status', ImportStatus::Skipped->value)
            ->assertCanSeeTableRecords([$rows[1]])
            ->assertCanNotSeeTableRecords([$rows[0]])
            ->removeTableFilters()
            ->selectTableRecords([$rows[0]->id])
            ->callAction(TestAction::make('category')->table()->bulk(), ['category' => 'LEDs'])
            ->callAction(TestAction::make('edit')->table($rows[0]), ['item' => null, 'category' => 'LEDs'])
            ->assertHasNoFormErrors();

        $key = array_key_first($page->get('locationTypes'));
        $page->set("locationTypes.{$key}", LocationType::Shelving->value)
            ->callAction('import')
            ->assertNotified('Imported 1 row');

        $this->assertSame('LED', Supply::query()->sole()->name);
        $this->assertSame(LocationType::Shelf, $this->location('Workbench > LEDs')->type);
    }

    public function test_a_receipt_item_can_be_linked_to_an_item_with_another_name(): void
    {
        $supply = Supply::factory()->create(['name' => 'LED']);
        $import = $this->receipts(['Shop', 1, '2026-12-20', 'Super bright LED 5mm (UL listed)', 10, 1, null, null, null, null, null, null]);

        Livewire::test(ImportFile::class)
            ->assertSee(['Shop, 1', 'Total: $10.00'])
            ->callAction(TestAction::make('edit')->table($import->rows->first()), ['item' => "supply:{$supply->id}"])
            ->assertHasNoFormErrors()
            ->assertSee('In the file: Super bright LED 5mm (UL listed)')
            ->callAction('import')
            ->assertNotified('Added 1 order');

        $this->assertSame($supply->id, Order::query()->sole()->items->sole()->supply_id);
        $this->assertSame(1, Supply::query()->count());
    }

    public function test_a_wrong_file_says_why(): void
    {
        $path = $this->excel([['Name of thing'], ['LED']]);

        Livewire::test(ImportFile::class)
            ->fillForm(['file' => UploadedFile::fake()->createWithContent('mine.xlsx', file_get_contents($path))])
            ->call('readFile')
            ->assertHasErrors('data.file')
            ->assertSee('The columns weren\'t found');

        $this->assertSame(0, Import::query()->count());
    }

    public function test_cancel_changes_nothing_and_others_do_not_see_the_preview(): void
    {
        $import = $this->inventory(['LED', 'Wall', 1, null, null, null]);

        $this->actingAs(User::factory()->create());
        Livewire::test(ImportFile::class)->assertDontSee('inventory.xlsx')->assertActionHidden('import');

        $this->actingAs($this->user);
        Livewire::test(ImportFile::class)->callAction('cancel');

        $this->assertModelMissing($import);
        $this->assertSame(0, Supply::query()->count());
    }

    // Locations without a position

    public function test_imported_drawers_are_shown_without_a_position_and_can_get_one(): void
    {
        $this->inventory(['Nut', 'Wall > M2 > M2 Nut', 1, null, null, null], ['LED', 'Wall > LEDs', 1, null, null, null])->run();
        [$wall, $drawer, $compartment] = array_map($this->location(...), ['Wall', 'Wall > M2', 'Wall > M2 > M2 Nut']);

        Livewire::test(LocationMap::class)->assertSee(['This board has no size yet', 'No position', 'LEDs']);
        Livewire::test(ViewLocation::class, ['record' => $wall->id])->assertSee(['Drawers and hooks', 'M2']);
        Livewire::test(ViewLocation::class, ['record' => $drawer->id])->assertSee(['No position', 'M2 Nut']);

        // It can be renamed before there is a map to put it on.
        Livewire::test(ViewLocation::class, ['record' => $compartment->id])
            ->callAction(EditAction::class, ['name' => 'M2 nuts'])
            ->assertHasNoFormErrors();

        Livewire::test(ViewLocation::class, ['record' => $wall->id])
            ->callAction(EditAction::class, ['grid_columns' => 10, 'grid_rows' => 10])
            ->assertHasNoFormErrors()
            ->assertSee(['10 columns, 10 rows', 'No position']);

        Livewire::test(ViewLocation::class, ['record' => $drawer->id])
            ->callAction(EditAction::class, ['name' => 'M2'])
            ->assertHasNoFormErrors()
            ->callAction(EditAction::class, ['row' => 3])
            ->assertHasFormErrors(['column' => 'required'])
            ->setActionData(['column' => 2, 'width' => 4, 'height' => 2])
            ->callMountedAction()
            ->assertHasNoFormErrors();

        $this->assertSame('Wall > M2 (Row 3, Column 2)', $drawer->fresh()->fullNameWithPosition());
        Livewire::test(LocationMap::class)->assertSee('Row 3, Column 2');
    }
}
