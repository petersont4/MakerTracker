<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** The hours of labor and of printers on projects, and what an hour costs. */
    public function up(): void
    {
        // The labor rate that new projects start with, and the one of each project.
        Schema::table('site_settings', fn (Blueprint $table) => $table->decimal('labor_rate', 10, 2)->nullable());
        Schema::table('projects', fn (Blueprint $table) => $table->decimal('labor_rate', 10, 2)->nullable());

        Schema::table('tools', function (Blueprint $table) {
            $table->boolean('is_printer')->default(false);
            $table->decimal('hourly_rate', 10, 2)->nullable();
        });

        Schema::create('time_entries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained()->restrictOnDelete();
            // The printer. Empty for labor.
            $table->foreignId('tool_id')->nullable()->constrained()->restrictOnDelete();
            $table->unsignedInteger('minutes');
            // Only for a printer, so that a new rate doesn't change older prints. Labor has the rate of the project.
            $table->decimal('hourly_rate', 10, 2)->nullable();
            $table->date('worked_on');
            $table->string('note')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('time_entries');
        Schema::table('tools', fn (Blueprint $table) => $table->dropColumn(['is_printer', 'hourly_rate']));
        Schema::table('projects', fn (Blueprint $table) => $table->dropColumn('labor_rate'));
        Schema::table('site_settings', fn (Blueprint $table) => $table->dropColumn('labor_rate'));
    }
};
