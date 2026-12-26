<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tools', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->text('notes')->nullable();
            $table->timestamps();
        });

        Schema::create('supply_categories', function (Blueprint $table) {
            $table->id();
            $table->string('name')->unique();
            $table->timestamps();
        });

        Schema::create('supplies', function (Blueprint $table) {
            $table->id();
            $table->string('name')->unique();
            $table->foreignId('supply_category_id')->nullable()->constrained()->nullOnDelete();
            $table->string('unit');
            // What it is bought in, such as "spool". Null when it is bought by the piece, foot and so on.
            $table->string('package')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();
        });

        // Each purchase is of one tool or one supply, so one of the two ids is always filled in.
        // The cost, store, order number and date can be empty, for things bought long ago.
        Schema::create('purchases', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tool_id')->nullable()->constrained()->cascadeOnDelete();
            $table->foreignId('supply_id')->nullable()->constrained()->cascadeOnDelete();
            // Two spools of 1000 g at $19.99 each: 2 packages with a size of 1000 and a cost of 19.99.
            // Something bought loose has a size of 1. The database works out the totals.
            $table->decimal('packages', 12, 3);
            $table->decimal('package_size', 12, 3)->default(1);
            $table->decimal('package_cost', 12, 4)->nullable();
            $table->decimal('quantity', 18, 3)->storedAs('round(packages * package_size, 3)');
            $table->decimal('total_cost', 18, 2)->nullable()->storedAs('round(packages * package_cost, 2)');
            $table->string('store')->nullable()->index();
            $table->string('order_number')->nullable()->index();
            $table->date('purchased_on')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('purchases');
        Schema::dropIfExists('supplies');
        Schema::dropIfExists('supply_categories');
        Schema::dropIfExists('tools');
    }
};
