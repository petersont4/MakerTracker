<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Excel files that were uploaded. The rows are only there until the file is imported or the preview is closed. */
    public function up(): void
    {
        Schema::create('imports', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('type');
            $table->string('file_name');
            // The same for files with the same rows, to notice one that was imported before.
            $table->string('fingerprint', 64)->index();
            $table->json('skipped_columns');
            // The type that was chosen for each new location that isn't inside another one.
            $table->json('location_types')->nullable();
            $table->timestamp('imported_at')->nullable();
            $table->timestamps();
        });

        Schema::create('import_rows', function (Blueprint $table) {
            $table->id();
            $table->foreignId('import_id')->constrained()->cascadeOnDelete();
            // The number of the row in Excel.
            $table->unsignedInteger('number');
            // What the file says, by column.
            $table->json('data');
            // These can be changed in the preview. The item is a text such as "supply:12".
            $table->string('category')->nullable();
            $table->string('item_key')->nullable();
            $table->boolean('is_skipped')->default(false);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('import_rows');
        Schema::dropIfExists('imports');
    }
};
