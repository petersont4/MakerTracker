<?php

namespace Tests\Feature;

use App\Models\Location;
use App\Models\Supply;
use App\Models\Tool;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class SeveralLocationsMigrationTest extends TestCase
{
    // On MySQL, changing tables can't happen inside RefreshDatabase's transaction.
    use DatabaseMigrations;

    public function test_items_keep_the_location_they_had_when_there_was_only_one(): void
    {
        $migration = require database_path('migrations/2026_12_26_230000_allow_several_locations_per_item.php');
        $bin = Location::factory()->bin()->create();
        $tool = Tool::factory()->create();
        $supply = Supply::factory()->create();
        $without = Supply::factory()->create();

        $migration->down();
        DB::table('tools')->update(['location_id' => $bin->id]);
        DB::table('supplies')->where('id', $supply->id)->update(['location_id' => $bin->id]);
        $migration->up();

        $this->assertSame([$bin->id], $tool->locations->modelKeys());
        $this->assertSame([$bin->id], $supply->locations->modelKeys());
        $this->assertSame([], $without->locations->modelKeys());
    }
}
