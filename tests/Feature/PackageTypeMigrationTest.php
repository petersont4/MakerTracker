<?php

namespace Tests\Feature;

use App\Models\PackageType;
use App\Models\Supply;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class PackageTypeMigrationTest extends TestCase
{
    // On MySQL, changing tables can't happen inside RefreshDatabase's transaction.
    use DatabaseMigrations;

    public function test_supplies_keep_what_they_are_bought_in_when_the_list_moves_to_the_database(): void
    {
        $migration = require database_path('migrations/2026_12_26_210000_create_package_types_table.php');
        $supply = Supply::factory()->for(PackageType::query()->where('name', 'spool')->sole())->create();
        $loose = Supply::factory()->create();

        $migration->down();
        DB::table('supplies')->where('id', $supply->id)->update(['package' => 'tub']);
        $migration->up();

        $this->assertSame('tub', $supply->fresh()->purchasePackage());
        $this->assertNull($loose->fresh()->purchasePackage());
        $this->assertSame(6, PackageType::count());
    }
}
