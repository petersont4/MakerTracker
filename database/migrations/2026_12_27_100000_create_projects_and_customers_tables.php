<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Projects, the people they are for, and the statuses to choose from. */
    public function up(): void
    {
        Schema::create('customers', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('email')->nullable();
            $table->string('phone')->nullable();
            $table->text('address')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();
        });

        Schema::create('project_statuses', function (Blueprint $table) {
            $table->id();
            $table->string('name')->unique();
            // Whether the work is done. More than one status can mean that, such as "Complete" and "Delivered".
            $table->boolean('is_complete')->default(false);
            // "Complete" always stays, because invoices depend on it.
            $table->boolean('is_permanent')->default(false);
            // The order they are listed in.
            $table->unsignedInteger('position')->default(0);
            $table->timestamps();
        });

        // A few to start with. All but "Complete" can be renamed and deleted like any other.
        foreach (['Planned', 'In progress', 'On hold', 'Complete'] as $index => $name) {
            DB::table('project_statuses')->insert([
                'name' => $name,
                'is_complete' => $name === 'Complete',
                'is_permanent' => $name === 'Complete',
                'position' => $index + 1,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        Schema::create('projects', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            // Empty when it isn't for a customer. One with projects can't be deleted, and neither can a status in use.
            $table->foreignId('customer_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('project_status_id')->constrained()->restrictOnDelete();
            $table->text('notes')->nullable();
            $table->json('photos')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('projects');
        Schema::dropIfExists('project_statuses');
        Schema::dropIfExists('customers');
    }
};
