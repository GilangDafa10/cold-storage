<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Revisi lanjutan #15 (2026-09-23, disetujui user): "Biaya Transaksi
 * Otomatis" untuk Plug In & Overtime -- tarif FLAT per customer (bukan
 * per produk/pricing type seperti rate_cards, karena biaya ini murni soal
 * kejadian operasional per Inbound/Outbound Order, tidak berhubungan
 * dengan SKU/metode billing storage sama sekali). Default 0 -- boleh
 * diisi 0 (tidak ada validasi min:1 di form), sesuai catatan spec "Tarif
 * boleh bernilai 0".
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('customers', function (Blueprint $table) {
            $table->decimal('biaya_plugin', 12, 2)->default(0)->after('telp');
            $table->decimal('biaya_overtime', 12, 2)->default(0)->after('biaya_plugin');
        });
    }

    public function down(): void
    {
        Schema::table('customers', function (Blueprint $table) {
            $table->dropColumn(['biaya_plugin', 'biaya_overtime']);
        });
    }
};
