<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Moves what supplies are bought in, such as "spool", from a text on the supply to a list of its own. */
    public function up(): void
    {
        Schema::create('package_types', function (Blueprint $table) {
            $table->id();
            $table->string('name')->unique();
            $table->timestamps();
        });

        // A few to start with. They can be renamed and deleted like any other.
        $names = DB::table('supplies')->whereNotNull('package')->distinct()->pluck('package')
            ->merge(['bottle', 'box', 'pack', 'roll', 'spool'])
            ->unique()
            ->sort();

        foreach ($names as $name) {
            DB::table('package_types')->insert(['name' => $name, 'created_at' => now(), 'updated_at' => now()]);
        }

        Schema::table('supplies', function (Blueprint $table) {
            // One that is in use can't be deleted: its purchases are priced per package.
            $table->foreignId('package_type_id')->nullable()->after('unit')->constrained()->restrictOnDelete();
        });

        foreach (DB::table('package_types')->pluck('id', 'name') as $name => $id) {
            DB::table('supplies')->where('package', $name)->update(['package_type_id' => $id]);
        }

        Schema::table('supplies', fn (Blueprint $table) => $table->dropColumn('package'));
    }

    public function down(): void
    {
        Schema::table('supplies', fn (Blueprint $table) => $table->string('package')->nullable());

        foreach (DB::table('package_types')->pluck('name', 'id') as $id => $name) {
            DB::table('supplies')->where('package_type_id', $id)->update(['package' => $name]);
        }

        Schema::table('supplies', fn (Blueprint $table) => $table->dropConstrainedForeignId('package_type_id'));
        Schema::dropIfExists('package_types');
    }
};
