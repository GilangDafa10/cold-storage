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
        Schema::table('cage_assets', fn (Blueprint $table) => $table->decimal('individual_tare_kg', 10, 2)->nullable());
        Schema::table('pallet_types', fn (Blueprint $table) => $table->string('asset_code_prefix', 1)->nullable());
        Schema::create('asset_number_sequences', function (Blueprint $table) {
            $table->string('prefix', 1)->primary();
            $table->unsignedInteger('last_number')->default(0);
        });
        $last = ['C' => 0, 'P' => 0];
        DB::table('cage_assets')->select('id', 'kode', 'barcode')->orderBy('id')->chunkById(500, function ($assets) use (&$last) {
            foreach ($assets as $asset) {
                foreach ([$asset->kode, $asset->barcode] as $identity) {
                    if (preg_match('/^([CP])(\d{5})$/', $identity, $match)) {
                        $last[$match[1]] = max($last[$match[1]], (int) $match[2]);
                    }
                }
            }
        });
        foreach ($last as $prefix => $number) {
            DB::table('asset_number_sequences')->insert(['prefix' => $prefix, 'last_number' => $number]);
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('asset_number_sequences');
        Schema::table('pallet_types', fn (Blueprint $table) => $table->dropColumn('asset_code_prefix'));
        Schema::table('cage_assets', fn (Blueprint $table) => $table->dropColumn('individual_tare_kg'));
    }
};
