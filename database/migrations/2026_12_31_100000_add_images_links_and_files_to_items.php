<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        foreach (['tools', 'supplies'] as $items) {
            Schema::table($items, function (Blueprint $table) {
                $table->string('image')->nullable();
                // The page of the item in a store.
                $table->text('purchase_url')->nullable();
            });
        }

        // A file or a link, such as a datasheet. Each one is of one tool or one supply.
        Schema::create('attachments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tool_id')->nullable()->constrained()->cascadeOnDelete();
            $table->foreignId('supply_id')->nullable()->constrained()->cascadeOnDelete();
            $table->string('name');
            // One of these two is always filled in.
            $table->string('file')->nullable();
            $table->text('url')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('attachments');

        foreach (['tools', 'supplies'] as $items) {
            Schema::table($items, fn (Blueprint $table) => $table->dropColumn(['image', 'purchase_url']));
        }
    }
};
