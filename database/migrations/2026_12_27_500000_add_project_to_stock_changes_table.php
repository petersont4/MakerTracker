<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** The project that something was used for. One that used something can't be deleted. */
    public function up(): void
    {
        Schema::table('stock_changes', function (Blueprint $table) {
            $table->foreignId('project_id')->nullable()->constrained()->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('stock_changes', function (Blueprint $table) {
            $table->dropConstrainedForeignId('project_id');
        });
    }
};
