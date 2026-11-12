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
        Schema::create('receipt_number_allocations', fn (Blueprint $table) => $table->bigIncrements('id'));
        Schema::table('cages', fn (Blueprint $table) => $table->string('receipt_number', 9)->nullable()->unique());
        DB::table('cages')->orderBy('id')->chunkById(500, function ($cages) {
            foreach ($cages as $cage) {
                do {
                    $number = DB::table('receipt_number_allocations')->insertGetId([]);
                    $code = 'R'.str_pad((string) $number, 8, '0', STR_PAD_LEFT);
                } while (DB::table('cage_assets')->where('kode', $code)->orWhere('barcode', $code)->exists());
                DB::table('cages')->where('id', $cage->id)->update(['receipt_number' => $code]);
            }
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('cages', fn (Blueprint $table) => $table->dropUnique(['receipt_number']));
        Schema::table('cages', fn (Blueprint $table) => $table->dropColumn('receipt_number'));
        Schema::dropIfExists('receipt_number_allocations');
    }
};
