<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('locations', function (Blueprint $table) {
            $table->unsignedSmallInteger('kolom')->nullable();
            $table->string('legacy_kode')->nullable()->unique();
            $table->unique(['chamber', 'baris', 'kolom'], 'locations_floor_coordinates_unique');
        });
        Schema::table('cages', function (Blueprint $table) {
            $table->unsignedInteger('stack_position')->nullable();
        });
        // Coordinates require a physical survey; never infer a column from a legacy level.
        foreach (DB::table('cages')->whereNotNull('location_id')->where('status', '!=', 'OUT')->distinct()->pluck('location_id') as $locationId) {
            $ids = DB::table('cages')->where('location_id', $locationId)->where('status', '!=', 'OUT')
                ->orderByRaw('CASE WHEN placed_at IS NULL THEN 0 ELSE 1 END')->orderBy('placed_at')->orderBy('id')->pluck('id');
            foreach ($ids as $index => $id) {
                DB::table('cages')->where('id', $id)->update(['stack_position' => $index + 1]);
            }
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('cages', fn (Blueprint $table) => $table->dropColumn('stack_position'));
        Schema::table('locations', function (Blueprint $table) {
            $table->dropUnique('locations_floor_coordinates_unique');
            $table->dropUnique(['legacy_kode']);
            $table->dropColumn(['kolom', 'legacy_kode']);
        });
    }
};
