<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** The images that still have to be downloaded after an import, and the ones that couldn't be. */
    public function up(): void
    {
        Schema::create('import_images', function (Blueprint $table) {
            $table->id();
            $table->foreignId('import_id')->constrained()->cascadeOnDelete();
            // Each one is for one tool or one supply.
            $table->foreignId('tool_id')->nullable()->constrained()->cascadeOnDelete();
            $table->foreignId('supply_id')->nullable()->constrained()->cascadeOnDelete();
            $table->text('url');
            // Why it couldn't be downloaded.
            $table->text('error')->nullable();
            $table->timestamp('downloaded_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('import_images');
    }
};
