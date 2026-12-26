<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** What was ordered. An item becomes a purchase when it is received, so an order can have any number of those. */
    public function up(): void
    {
        Schema::create('orders', function (Blueprint $table) {
            $table->id();
            $table->string('store')->index();
            $table->string('order_number')->nullable()->index();
            $table->date('ordered_on');
            $table->date('expected_on')->nullable()->index();
            // A number, or the address of a page that shows where it is.
            $table->string('tracking', 2048)->nullable();
            // Entered once, and spread across the items by price.
            $table->decimal('shipping', 12, 2)->nullable();
            $table->decimal('tax', 12, 2)->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();
        });

        Schema::create('order_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained()->cascadeOnDelete();
            // One of the two is filled in. Both are null when the tool or supply was deleted later.
            $table->foreignId('tool_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('supply_id')->nullable()->constrained()->nullOnDelete();
            // The same as in purchases. The cost is without shipping and tax.
            $table->decimal('packages', 12, 3);
            $table->decimal('package_size', 12, 3)->default(1);
            $table->decimal('package_cost', 12, 4)->nullable();
            // How many of the packages won't come anymore, and why.
            $table->decimal('canceled_packages', 12, 3)->default(0);
            $table->string('cancel_note')->nullable();
            $table->timestamps();
        });

        Schema::table('purchases', function (Blueprint $table) {
            // Null when it was added without an order. Deleting an order keeps what was received.
            $table->foreignId('order_item_id')->nullable()->constrained()->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('purchases', fn (Blueprint $table) => $table->dropConstrainedForeignId('order_item_id'));
        Schema::dropIfExists('order_items');
        Schema::dropIfExists('orders');
    }
};
