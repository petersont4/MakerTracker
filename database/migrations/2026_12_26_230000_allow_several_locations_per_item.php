<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const LINK_TABLES = ['tools' => ['location_tool', 'tool_id'], 'supplies' => ['location_supply', 'supply_id']];

    /** Moves the location of each tool and supply to a table with a row per location, so there can be several. */
    public function up(): void
    {
        foreach (self::LINK_TABLES as $items => [$links, $itemId]) {
            Schema::create($links, function (Blueprint $table) use ($items, $itemId) {
                $table->foreignId('location_id')->constrained()->cascadeOnDelete();
                $table->foreignId($itemId)->constrained($items)->cascadeOnDelete();
                $table->primary(['location_id', $itemId]);
            });

            DB::table($links)->insertUsing(
                ['location_id', $itemId],
                DB::table($items)->whereNotNull('location_id')->select('location_id', 'id'),
            );

            Schema::table($items, fn (Blueprint $table) => $table->dropConstrainedForeignId('location_id'));
        }
    }

    /** An item with several locations goes back to one of them. */
    public function down(): void
    {
        foreach (self::LINK_TABLES as $items => [$links, $itemId]) {
            Schema::table($items, function (Blueprint $table) {
                $table->foreignId('location_id')->nullable()->constrained()->nullOnDelete();
            });

            foreach (DB::table($links)->pluck('location_id', $itemId) as $id => $locationId) {
                DB::table($items)->where('id', $id)->update(['location_id' => $locationId]);
            }

            Schema::drop($links);
        }
    }
};
