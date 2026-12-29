<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('site_settings', function (Blueprint $table) {
            // The markup in percent that new projects start with.
            $table->decimal('markup', 6, 2)->nullable();
            // The top of estimates and invoices.
            $table->string('business_name')->nullable();
            $table->text('business_address')->nullable();
            $table->string('business_email')->nullable();
            $table->string('business_phone')->nullable();
            $table->string('logo')->nullable();
            // Kept here and not worked out from the invoices, so the number of a deleted one isn't used again.
            $table->unsignedInteger('next_invoice_number')->default(1001);
        });

        Schema::table('projects', fn (Blueprint $table) => $table->decimal('markup', 6, 2)->nullable());

        // The hours that a project will take in total, for its estimate.
        Schema::create('expected_hours', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            // The printer. Empty for labor.
            $table->foreignId('tool_id')->nullable()->constrained()->cascadeOnDelete();
            $table->unsignedInteger('minutes');
            $table->timestamps();
        });

        // Such as shipping, or a discount, which is below 0.
        Schema::create('project_charges', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->string('description');
            $table->decimal('amount', 10, 2);
            $table->timestamps();
        });

        Schema::create('payment_methods', function (Blueprint $table) {
            $table->id();
            $table->string('name')->unique();
            // The order they are listed in.
            $table->unsignedInteger('position')->default(0);
            $table->timestamps();
        });

        // A few to start with. They can be renamed and deleted like any other.
        foreach (['Cash', 'Check', 'Card', 'Venmo'] as $index => $name) {
            DB::table('payment_methods')->insert(['name' => $name, 'position' => $index + 1, 'created_at' => now(), 'updated_at' => now()]);
        }

        Schema::create('payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained()->restrictOnDelete();
            $table->foreignId('payment_method_id')->constrained()->restrictOnDelete();
            $table->decimal('amount', 10, 2);
            $table->date('paid_on');
            $table->string('note')->nullable();
            $table->timestamps();
        });

        Schema::create('invoices', function (Blueprint $table) {
            $table->id();
            $table->unsignedInteger('number')->unique();
            // A project has one invoice at most.
            $table->foreignId('project_id')->unique()->constrained()->restrictOnDelete();
            $table->date('issued_on');
            $table->date('due_on')->nullable();
            $table->timestamps();
        });

        // Copies, so that an invoice never changes along with what it was made from.
        Schema::create('invoice_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('invoice_id')->constrained()->cascadeOnDelete();
            $table->string('description');
            // As it is shown, such as "12.5 ft" or "3 h 15 min at $25.00 per hour".
            $table->string('quantity')->nullable();
            $table->decimal('amount', 12, 2);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        foreach (['invoice_lines', 'invoices', 'payments', 'payment_methods', 'project_charges', 'expected_hours'] as $table) {
            Schema::dropIfExists($table);
        }

        Schema::table('projects', fn (Blueprint $table) => $table->dropColumn('markup'));
        Schema::table('site_settings', fn (Blueprint $table) => $table->dropColumn([
            'markup', 'business_name', 'business_address', 'business_email', 'business_phone', 'logo', 'next_invoice_number',
        ]));
    }
};
