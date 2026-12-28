<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** What projects still need: some of it is in stock and set aside, some is on order, and the rest has to be ordered. */
    public function up(): void
    {
        Schema::create('needed_supplies', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->foreignId('supply_id')->constrained()->cascadeOnDelete();
            $table->decimal('to_order', 18, 3)->default(0);
            $table->decimal('set_aside', 18, 3)->default(0);
            $table->timestamps();
            $table->unique(['project_id', 'supply_id']);
        });

        // One item on an order can be for several projects.
        Schema::create('needed_supply_order_item', function (Blueprint $table) {
            $table->foreignId('needed_supply_id')->constrained()->cascadeOnDelete();
            $table->foreignId('order_item_id')->constrained()->cascadeOnDelete();
            // How much of the item is for that project and still has to arrive.
            $table->decimal('quantity', 18, 3)->default(0);
            $table->primary(['needed_supply_id', 'order_item_id']);
        });

        Schema::table('stock_changes', function (Blueprint $table) {
            // How much of what a project used was on its list, so that it can go back when the use is undone.
            $table->decimal('needed_quantity', 18, 3)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('stock_changes', fn (Blueprint $table) => $table->dropColumn('needed_quantity'));
        Schema::dropIfExists('needed_supply_order_item');
        Schema::dropIfExists('needed_supplies');
    }
};
