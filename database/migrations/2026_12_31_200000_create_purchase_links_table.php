<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** An item can be for sale in several stores, so it has a list of links instead of one URL. */
return new class extends Migration
{
    private const ITEMS = ['tools' => 'tool_id', 'supplies' => 'supply_id'];

    public function up(): void
    {
        // Each link is of one tool or one supply.
        Schema::create('purchase_links', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tool_id')->nullable()->constrained()->cascadeOnDelete();
            $table->foreignId('supply_id')->nullable()->constrained()->cascadeOnDelete();
            $table->string('store')->nullable();
            $table->text('url');
            // The order they are listed in.
            $table->unsignedInteger('position')->default(0);
            $table->timestamps();
        });

        foreach (self::ITEMS as $items => $key) {
            DB::table('purchase_links')->insertUsing(
                [$key, 'url', 'position', 'created_at', 'updated_at'],
                DB::table($items)->whereNotNull('purchase_url')->selectRaw('id, purchase_url, 1, updated_at, updated_at'),
            );

            Schema::table($items, fn (Blueprint $table) => $table->dropColumn('purchase_url'));
        }
    }

    public function down(): void
    {
        foreach (self::ITEMS as $items => $key) {
            Schema::table($items, fn (Blueprint $table) => $table->text('purchase_url')->nullable());

            // Only the first one fits.
            foreach (DB::table('purchase_links')->whereNotNull($key)->orderByDesc('position')->orderByDesc('id')->get() as $link) {
                DB::table($items)->where('id', $link->{$key})->update(['purchase_url' => $link->url]);
            }
        }

        Schema::dropIfExists('purchase_links');
    }
};
