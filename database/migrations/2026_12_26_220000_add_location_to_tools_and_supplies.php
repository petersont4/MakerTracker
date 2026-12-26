<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Where each tool and supply is kept. Deleting a place keeps the things in it, without a place. */
    public function up(): void
    {
        foreach (['tools', 'supplies'] as $items) {
            Schema::table($items, function (Blueprint $table) {
                $table->foreignId('location_id')->nullable()->constrained()->nullOnDelete();
            });
        }
    }

    public function down(): void
    {
        foreach (['tools', 'supplies'] as $items) {
            Schema::table($items, function (Blueprint $table) {
                $table->dropConstrainedForeignId('location_id');
            });
        }
    }
};
