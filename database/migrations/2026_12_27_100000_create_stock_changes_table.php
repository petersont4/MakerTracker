<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Everything that ever went into or out of stock. How much there is now is what these add up to. */
    public function up(): void
    {
        Schema::create('stock_changes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('supply_id')->constrained()->cascadeOnDelete();
            // Null when the location isn't known. Stock in a location that gets deleted goes there too.
            $table->foreignId('location_id')->nullable()->constrained()->nullOnDelete();
            // The purchase it came from, which has its cost. Null for something found, and for a move.
            $table->foreignId('purchase_id')->nullable()->constrained()->cascadeOnDelete();
            $table->string('type');
            // Below 0 when it went out.
            $table->decimal('quantity', 18, 3);
            $table->string('reason')->nullable();
            // The same for changes made in one go, which are undone together. Null for purchases.
            $table->ulid('batch')->nullable()->index();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamps();
        });

        Schema::table('supplies', function (Blueprint $table) {
            $table->decimal('minimum_stock', 12, 3)->nullable();
        });

        // Everything bought so far is in stock: in the location of the supply, or in none when it has several.
        DB::table('stock_changes')->insertUsing(
            ['supply_id', 'location_id', 'purchase_id', 'type', 'quantity', 'created_at', 'updated_at'],
            DB::table('purchases')->whereNotNull('supply_id')->select('supply_id')
                ->selectRaw('(select case when count(*) = 1 then min(location_supply.location_id) end from location_supply where location_supply.supply_id = purchases.supply_id)')
                ->addSelect('id')
                ->selectRaw("'purchase'")
                ->addSelect('quantity', 'created_at', 'updated_at'),
        );
    }

    public function down(): void
    {
        Schema::table('supplies', fn (Blueprint $table) => $table->dropColumn('minimum_stock'));
        Schema::dropIfExists('stock_changes');
    }
};
