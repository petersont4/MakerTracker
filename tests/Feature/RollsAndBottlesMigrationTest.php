<?php

namespace Tests\Feature;

use App\Enums\Unit;
use App\Models\Location;
use App\Models\Purchase;
use App\Models\Spool;
use App\Models\StockChange;
use App\Models\Supply;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RollsAndBottlesMigrationTest extends TestCase
{
    use RefreshDatabase;

    /** @param  list<array{0: ?Purchase, 1: ?Location, 2: string, 3: float}>  $changes */
    private function countedPerLocation(Supply $supply, array $changes): void
    {
        $supply->spools()->delete();
        $supply->stockChanges()->delete();

        foreach ($changes as [$purchase, $location, $type, $quantity]) {
            $supply->stockChanges()->create(['purchase_id' => $purchase?->id, 'location_id' => $location?->id, 'type' => $type, 'quantity' => $quantity, 'batch' => null]);
        }

        $supply->locations()->sync($supply->stockChanges()->whereNotNull('location_id')->distinct()->pluck('location_id'));
    }

    private function migrate(): void
    {
        (require database_path('migrations/2026_12_27_400000_divide_measured_stock_into_rolls_and_bottles.php'))->up();
    }

    /** @return list<array{0: float, 1: ?int}> What is left of each one and where it is, in the order they were made. */
    private function rolls(Supply $supply): array
    {
        return $supply->spools()->orderBy('id')->get()->map(fn (Spool $spool) => [$spool->left(), $spool->location_id])->all();
    }

    public function test_stock_per_location_becomes_rolls(): void
    {
        [$shelf, $drawer] = Location::factory()->bin()->count(2)->create();
        $wire = Supply::factory()->create(['unit' => Unit::Feet]);
        $new = Purchase::factory()->for($wire)->create(['packages' => 1, 'package_size' => 100, 'purchased_on' => '2026-11-01']);
        $old = Purchase::factory()->for($wire)->create(['packages' => 3, 'package_size' => 50, 'purchased_on' => '2026-01-01']);

        // 130 of the oldest 150 ft is gone, 5 ft was found, and what is left is divided over two locations.
        $this->countedPerLocation($wire, [
            [$new, $shelf, 'purchase', 100],
            [$old, $shelf, 'purchase', 150],
            [$old, $shelf, 'shrink', -130],
            [null, $shelf, 'found', 5],
            [null, $shelf, 'move', -20],
            [null, $drawer, 'move', 20],
        ]);

        $screws = Supply::factory()->create(['unit' => Unit::Pieces]);
        Purchase::factory()->for($screws)->create(['packages' => 100]);
        $before = $screws->stockChanges()->get()->toArray();

        $this->migrate();
        // Again, because it must leave alone what is divided already.
        $this->migrate();

        $this->assertSame([[0.0, null], [0.0, null], [20.0, $drawer->id], [105.0, $shelf->id]], $this->rolls($wire));
        $wire = $wire->fresh();
        $this->assertSame([125.0, 105.0, 20.0], [$wire->totalStock(), $wire->stockAt($shelf->id), $wire->stockAt($drawer->id)]);
        $this->assertSame(0, $wire->stockChanges()->whereNull('spool_id')->count());
        $this->assertSame(-130.0, (float) $wire->stockChanges()->where('reason', StockChange::USED_BEFORE)->sum('quantity'));

        $this->assertSame($before, $screws->stockChanges()->get()->toArray());
        $this->assertSame(0, $screws->spools()->count());

        // They work like any other from here on.
        $wire->useFromSpool($wire->spools()->orderByDesc('id')->first(), 105);
        $new->fresh()->update(['package_size' => 110]);
        $this->assertSame(30.0, $wire->fresh()->totalStock());
    }

    public function test_something_loose_or_only_counted_becomes_one_roll(): void
    {
        $shelf = Location::factory()->bin()->create();
        $loose = Supply::factory()->create(['unit' => Unit::Meters]);
        $purchase = Purchase::factory()->for($loose)->create(['packages' => 12.5, 'package_size' => 1]);
        $this->countedPerLocation($loose, [[$purchase, $shelf, 'purchase', 12.5]]);

        $counted = Supply::factory()->create(['unit' => Unit::Milliliters]);
        $this->countedPerLocation($counted, [[null, $shelf, 'found', 300]]);

        $this->migrate();

        $this->assertSame([[12.5, $shelf->id]], $this->rolls($loose));
        $this->assertSame([[300.0, $shelf->id]], $this->rolls($counted));
        $this->assertNull($counted->purchases()->sole()->package_cost);
    }
}
