<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Invoice;
use App\Models\Location;
use App\Models\Order;
use App\Models\Project;
use App\Models\SiteSetting;
use App\Models\Spool;
use App\Models\Supply;
use App\Models\TimeEntry;
use App\Models\Tool;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\TestCase;

class SampleDataTest extends TestCase
{
    // The command empties the database, which can't happen inside RefreshDatabase's transaction.
    use DatabaseMigrations;

    public function test_a_reset_replaces_the_data_and_keeps_the_accounts(): void
    {
        $user = User::factory()->create(['username' => 'pat']);
        SiteSetting::current()->save();

        // Twice, because sample data from the last time must not get in the way.
        foreach (range(1, 2) as $time) {
            $this->artisan('app:reset-sample-data', ['--force' => true])->assertSuccessful();

            $this->assertSame(25.0, SiteSetting::sole()->labor_rate);
            $this->assertSame($user->password, User::query()->where('username', 'pat')->sole()->password);
            $this->assertSame(4, User::count());
            $this->assertSame(7, Tool::count());
            $this->assertSame(8, TimeEntry::count());
            $this->assertSame([4, 3, 1], [Order::count(), Order::query()->open()->count(), Order::query()->late()->count()]);
            $this->assertSame(12, Supply::count());
            $this->assertSame([12, 11], [Spool::count(), Spool::query()->notEmpty()->count()]);
            $this->assertSame(3, Customer::count());
            $this->assertSame(6, Project::count());
            $this->assertSame([1001], Invoice::query()->pluck('number')->all());
            $this->assertSame(['M2 x 12 hex socket head screw', 'Sample Filament PETG Orange'], Supply::query()->low()->orderBy('name')->pluck('name')->all());
            $this->assertNoDrawersOverlap();
        }
    }

    /** The form refuses these, so sample data shouldn't have them either. */
    private function assertNoDrawersOverlap(): void
    {
        $this->assertGreaterThan(50, Location::count());

        foreach (Location::with('parent.children')->whereNotNull('row')->get() as $location) {
            $rectangle = [$location->row, $location->column, $location->width, $location->height];

            $this->assertCount(1, $location->parent->children->filter->covers(...$rectangle), $location->fullName());
            $this->assertLessThanOrEqual($location->parent->grid_columns + 1, $location->column + $location->width);
            $this->assertLessThanOrEqual($location->parent->grid_rows + 1, $location->row + $location->height);
        }
    }

    public function test_a_reset_asks_first(): void
    {
        SiteSetting::current()->save();
        $database = config('database.connections.'.config('database.default').'.database');
        $host = config('database.connections.'.config('database.default').'.host') ?? 'this computer';

        $this->artisan('app:reset-sample-data')
            ->expectsConfirmation("Delete everything in the database \"{$database}\" on {$host}, except the accounts?", 'no')
            ->assertSuccessful();

        $this->assertSame(1, SiteSetting::count());
    }

    /** @return array<string, array{string}> */
    public static function realSites(): array
    {
        return ['production' => ['production'], 'a short name for it' => ['prod'], 'a typing mistake' => ['develop']];
    }

    #[DataProvider('realSites')]
    public function test_the_real_site_is_never_reset(string $environment): void
    {
        SiteSetting::current()->save();
        $this->app['env'] = $environment;

        $this->artisan('app:reset-sample-data', ['--force' => true])->assertFailed();
        $this->assertSame(1, SiteSetting::count());

        try {
            $this->app->make(DatabaseSeeder::class)->__invoke();
            $this->fail('Sample data was added to the real site.');
        } catch (RuntimeException) {
            $this->assertSame(0, User::count());
        } finally {
            $this->app['env'] = 'testing';
        }
    }
}
