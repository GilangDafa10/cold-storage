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
        Schema::table('cage_assets', function (Blueprint $table) {
            $table->boolean('is_untagged_pallet')->default(false);
        });
        Schema::create('pallet_number_sequences', function (Blueprint $table) {
            $table->unsignedInteger('id')->primary();
            $table->unsignedBigInteger('last_number')->default(0);
        });
        DB::table('pallet_number_sequences')->insert(['id' => 1, 'last_number' => 0]);
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('pallet_number_sequences');
        Schema::table('cage_assets', fn (Blueprint $table) => $table->dropColumn('is_untagged_pallet'));
    }
};
