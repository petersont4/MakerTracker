<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Where new spools, rolls and bottles of a supply go. What is all in one location already keeps that one. */
    public function up(): void
    {
        Schema::table('supplies', function (Blueprint $table) {
            $table->foreignId('usual_location_id')->nullable()->constrained('locations')->nullOnDelete();
        });

        DB::table('supplies')->where('unit', '!=', 'pieces')->orderBy('id')->each(function (object $supply) {
            $locations = DB::table('location_supply')->where('supply_id', $supply->id)->pluck('location_id');

            if ($locations->count() === 1) {
                DB::table('supplies')->where('id', $supply->id)->update(['usual_location_id' => $locations->first()]);
            }
        });
    }

    public function down(): void
    {
        Schema::table('supplies', function (Blueprint $table) {
            $table->dropConstrainedForeignId('usual_location_id');
        });
    }
};
