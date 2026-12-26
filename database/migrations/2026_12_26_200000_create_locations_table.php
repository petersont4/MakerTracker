<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Every place something is kept, from a whole wall board down to one compartment of a drawer. */
    public function up(): void
    {
        Schema::create('locations', function (Blueprint $table) {
            $table->id();
            // What it is inside of. Empty for a board, shelving or filament row.
            $table->foreignId('parent_id')->nullable()->constrained('locations')->cascadeOnDelete();
            $table->string('type');
            $table->string('name')->nullable();
            $table->string('color', 7)->nullable();
            $table->string('photo')->nullable();

            // Where its top left corner is on the grid it is on, and its size in grid spaces.
            $table->unsignedSmallInteger('row')->nullable();
            $table->unsignedSmallInteger('column')->nullable();
            $table->unsignedSmallInteger('width')->nullable();
            $table->unsignedSmallInteger('height')->nullable();

            // The size of its own grid: the spaces of a board, or the compartments of a drawer.
            $table->unsignedSmallInteger('grid_columns')->nullable();
            $table->unsignedSmallInteger('grid_rows')->nullable();

            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('locations');
    }
};
