<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Review #1 (D-1, 2026-08-31): kolom "Pallet Denomination" di Laporan Stock
 * by Location/Aging & export-nya selama ini narik dari nama jenis palet
 * (palletType.nama, mis. "Pallet Kayu Standar") -- salah sumber. prd.md
 * §8.1 minta sumbernya "master produk (standar dus per palet)", yaitu
 * ANGKA (berapa dus muat dalam satu palet), bukan nama jenis palet.
 * Field-nya belum ada sama sekali di master produk sebelum migration ini.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->unsignedInteger('pallet_denomination')->nullable()->after('uom');
        });
    }

    public function down(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->dropColumn('pallet_denomination');
        });
    }
};
