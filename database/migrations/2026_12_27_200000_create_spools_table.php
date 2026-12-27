<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Filament is a supply with a brand, a material and a color. Each spool of it is tracked on its own. */
    public function up(): void
    {
        Schema::create('filament_materials', function (Blueprint $table) {
            $table->id();
            $table->string('name')->unique();
            $table->timestamps();
        });

        // A few to start with. They can be renamed and deleted like any other.
        foreach (['ABS', 'ASA', 'PETG', 'PLA', 'TPU'] as $name) {
            DB::table('filament_materials')->insert(['name' => $name, 'created_at' => now(), 'updated_at' => now()]);
        }

        Schema::create('filament_brands', function (Blueprint $table) {
            $table->id();
            $table->string('name')->unique();
            $table->timestamps();
        });

        // What the spools of a brand weigh without filament. A brand can have several, such as plastic and cardboard.
        Schema::create('empty_spools', function (Blueprint $table) {
            $table->id();
            $table->foreignId('filament_brand_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->decimal('weight', 12, 3);
            $table->timestamps();
        });

        Schema::table('supplies', function (Blueprint $table) {
            // These are filled in for filament only, and those in use can't be deleted.
            $table->foreignId('filament_brand_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('filament_material_id')->nullable()->constrained()->restrictOnDelete();
            $table->string('color_name')->nullable();
            $table->string('color_hex', 7)->nullable();
        });

        Schema::create('spools', function (Blueprint $table) {
            // Also the number that people see and can write on the spool.
            $table->id();
            $table->foreignId('supply_id')->constrained()->cascadeOnDelete();
            $table->foreignId('purchase_id')->constrained()->cascadeOnDelete();
            $table->foreignId('location_id')->nullable()->constrained()->nullOnDelete();
            // Null until it was weighed for the first time.
            $table->foreignId('empty_spool_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamps();
        });

        Schema::table('stock_changes', function (Blueprint $table) {
            // Filled in for filament only.
            $table->foreignId('spool_id')->nullable()->constrained()->cascadeOnDelete();
            // The purchase whose cost counts, when that isn't the one it came from.
            $table->foreignId('cost_purchase_id')->nullable()->constrained('purchases')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('stock_changes', function (Blueprint $table) {
            $table->dropConstrainedForeignId('cost_purchase_id');
            $table->dropConstrainedForeignId('spool_id');
        });
        Schema::dropIfExists('spools');
        Schema::table('supplies', function (Blueprint $table) {
            $table->dropConstrainedForeignId('filament_brand_id');
            $table->dropConstrainedForeignId('filament_material_id');
            $table->dropColumn(['color_name', 'color_hex']);
        });
        Schema::dropIfExists('empty_spools');
        Schema::dropIfExists('filament_brands');
        Schema::dropIfExists('filament_materials');
    }
};
