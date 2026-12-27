<?php

use Carbon\CarbonImmutable;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Supplies measured by weight, length or volume were counted per location. From now on each roll and
     * bottle has its own record in the spools table, as filament does. What is gone comes off the oldest ones,
     * and each one goes to the location that has the most left to place.
     *
     * Their old changes are replaced, because those don't say which roll or bottle they were about.
     */
    public function up(): void
    {
        DB::table('supplies')->where('unit', '!=', 'pieces')->orderBy('id')->each(function (object $supply) {
            $changes = DB::table('stock_changes')->where('supply_id', $supply->id)->whereNull('spool_id')->get();

            if ($changes->isNotEmpty()) {
                $this->divide($supply->id, $changes);
            }
        });
    }

    /** There is no way back to stock without rolls, and the stock itself stays right without one. */
    public function down(): void {}

    /** @param  Collection<int, object>  $changes */
    private function divide(int $supplyId, Collection $changes): void
    {
        $sum = fn (string $column) => $changes->groupBy(fn (object $change) => (string) $change->{$column})
            ->map(fn (Collection $changes) => round($changes->sum('quantity'), 3))
            ->all();

        $leftPerPurchase = $sum('purchase_id');
        $leftPerLocation = array_filter($sum('location_id'), fn (float $left) => $left > 0);
        $found = max(0, $leftPerPurchase[''] ?? 0);

        $purchases = DB::table('purchases')->where('supply_id', $supplyId)
            ->orderByRaw('purchased_on is not null')->orderBy('purchased_on')->orderBy('id')->get();

        if ($purchases->isEmpty() && $found > 0) {
            // It was only ever counted. Every roll belongs to a purchase, so it gets one without any details.
            $id = DB::table('purchases')->insertGetId(['supply_id' => $supplyId, 'packages' => 1, 'package_size' => $found, 'created_at' => now(), 'updated_at' => now()]);
            $purchases = DB::table('purchases')->where('id', $id)->get();
            $leftPerPurchase = [$id => $found];
            $found = 0;
        }

        $containers = $purchases->flatMap(function (object $purchase) use ($leftPerPurchase) {
            // The same as Purchase::containerCount(). Something bought loose is one roll.
            $isLoose = $purchase->package_size == 1 || $purchase->packages != (int) $purchase->packages;
            $size = (float) ($isLoose ? $purchase->quantity : $purchase->package_size);
            $gone = round($purchase->quantity - ($leftPerPurchase[$purchase->id] ?? 0), 3);
            $containers = [];

            for ($i = 0; $i < ($isLoose ? 1 : (int) $purchase->packages); $i++) {
                $taken = min($gone, $size);
                $gone = round($gone - $taken, 3);
                $containers[] = ['purchase' => $purchase, 'size' => $size, 'taken' => $taken, 'found' => 0, 'left' => round($size - $taken, 3), 'location_id' => null];
            }

            return $containers;
        })->all();

        if ($containers !== [] && $found > 0) {
            $last = array_key_last($containers);
            $containers[$last]['found'] = $found;
            $containers[$last]['left'] = round($containers[$last]['left'] + $found, 3);
        }

        // The fullest one first, each to the location with the most left to place.
        foreach (collect($containers)->where('left', '>', 0)->sortByDesc('left')->keys() as $index) {
            arsort($leftPerLocation);
            $locationId = array_key_first($leftPerLocation);

            if ($locationId !== null) {
                $leftPerLocation[$locationId] -= $containers[$index]['left'];
                $containers[$index]['location_id'] = $locationId === '' ? null : $locationId;
            }
        }

        DB::table('stock_changes')->whereIn('id', $changes->pluck('id'))->delete();

        foreach ($containers as $container) {
            $this->add($supplyId, $container);
        }

        // The locations of a supply like this are where its rolls and bottles are.
        DB::table('location_supply')->where('supply_id', $supplyId)
            ->whereNotIn('location_id', collect($containers)->pluck('location_id')->filter()->all())
            ->delete();
    }

    /** @param  array<string, mixed>  $container */
    private function add(int $supplyId, array $container): void
    {
        $times = ['created_at' => $container['purchase']->created_at ?? CarbonImmutable::now(), 'updated_at' => now()];

        $spoolId = DB::table('spools')->insertGetId([
            'supply_id' => $supplyId,
            'purchase_id' => $container['purchase']->id,
            'location_id' => $container['location_id'],
            ...$times,
        ]);

        $changes = [
            ['purchase', $container['size'], $container['purchase']->id, null],
            ['shrink', -$container['taken'], $container['purchase']->id, 'Used before'],
            ['found', $container['found'], null, 'Count'],
        ];

        foreach ($changes as [$type, $quantity, $purchaseId, $reason]) {
            if ($quantity != 0) {
                DB::table('stock_changes')->insert([
                    'supply_id' => $supplyId,
                    'spool_id' => $spoolId,
                    'location_id' => $container['location_id'],
                    'purchase_id' => $purchaseId,
                    'type' => $type,
                    'quantity' => $quantity,
                    'reason' => $reason,
                    // Null for the purchase itself, which can't be undone.
                    'batch' => null,
                    ...$times,
                ]);
            }
        }
    }
};
