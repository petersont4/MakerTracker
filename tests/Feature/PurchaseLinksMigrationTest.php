<?php

namespace Tests\Feature;

use App\Models\PurchaseLink;
use App\Models\Supply;
use App\Models\Tool;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class PurchaseLinksMigrationTest extends TestCase
{
    // On MySQL, changing tables can't happen inside RefreshDatabase's transaction.
    use DatabaseMigrations;

    public function test_a_purchase_url_becomes_the_first_link(): void
    {
        $migration = require database_path('migrations/2026_12_31_200000_create_purchase_links_table.php');
        $supply = Supply::factory()->create();
        $tool = Tool::factory()->create();
        Tool::factory()->create();

        $migration->down();
        DB::table('supplies')->where('id', $supply->id)->update(['purchase_url' => 'https://example.com/supply']);
        DB::table('tools')->where('id', $tool->id)->update(['purchase_url' => 'https://example.com/tool']);
        $migration->up();

        $this->assertSame('https://example.com/supply', $supply->purchaseLinks()->sole()->url);
        $this->assertSame('https://example.com/tool', $tool->purchaseLinks()->sole()->url);
        $this->assertSame(2, PurchaseLink::count());
    }
}
