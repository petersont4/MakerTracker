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
            $table->text('notes')->nullable();
            $table->timestamps();
        });

        // Each purchase is of one tool or one supply, so one of the two ids is always filled in.
        // The store, date and cost can be empty, for things bought long ago.
        Schema::create('purchases', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tool_id')->nullable()->constrained()->cascadeOnDelete();
            $table->foreignId('supply_id')->nullable()->constrained()->cascadeOnDelete();
            $table->decimal('quantity', 12, 3);
            $table->decimal('cost', 10, 2)->nullable();
            $table->string('store')->nullable()->index();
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
