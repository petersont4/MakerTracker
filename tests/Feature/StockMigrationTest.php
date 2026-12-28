<?php

namespace Tests\Feature;

use App\Models\Location;
use App\Models\Purchase;
use App\Models\Supply;
use App\Models\Tool;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Tests\TestCase;

class StockMigrationTest extends TestCase
{
    // On MySQL, changing tables can't happen inside RefreshDatabase's transaction.
    use DatabaseMigrations;

    public function test_everything_bought_before_is_in_stock(): void
    {
        $migration = require database_path('migrations/2026_12_27_100000_create_stock_changes_table.php');
        // This one was added after it, and changes the same table.
        $spools = require database_path('migrations/2026_12_27_200000_create_spools_table.php');
        $projects = require database_path('migrations/2026_12_27_500000_add_project_to_stock_changes_table.php');
        $needed = require database_path('migrations/2026_12_29_100000_create_needed_supplies_tables.php');
        [$bin, $other] = Location::factory()->bin()->count(2)->create();
        $one = Supply::factory()->hasAttached($bin)->create();
        $several = Supply::factory()->hasAttached($bin)->hasAttached($other)->create();
        $none = Supply::factory()->create();

        foreach ([$one, $one, $several, $none] as $supply) {
            Purchase::factory()->for($supply)->create(['packages' => 2, 'package_size' => 50]);
        }
        Purchase::factory()->forTool(Tool::factory()->create())->create();

        $needed->down();
        $projects->down();
        $spools->down();
        $migration->down();
        $migration->up();
        $spools->up();
        $projects->up();
        $needed->up();

        $this->assertSame(200.0, $one->fresh()->stockAt($bin->id));
        $this->assertSame(100.0, $several->fresh()->stockAt(null));
        $this->assertSame(100.0, $none->fresh()->stockAt(null));
        $this->assertSame(400.0, $one->fresh()->totalStock() + $several->fresh()->totalStock() + $none->fresh()->totalStock());
    }
}
