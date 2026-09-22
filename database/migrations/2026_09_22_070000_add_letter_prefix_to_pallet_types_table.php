<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Revisi P0 Item 1 (2026-09-22, disetujui user): Cage ID jadi identitas
 * ASET PERMANEN, format {huruf}-{4 digit} (mis. A-0001) -- hurufnya
 * BUKAN prefix tetap, tapi KODE JENIS PALET (A=tare 45kg, B=tare 60kg,
 * dst, keputusan eksplisit user). Nullable dulu (pallet_types existing
 * belum punya huruf) -- diisi manual oleh admin sebelum generate cage
 * asset pertama untuk jenis palet itu (CageAssetIdGenerator akan gagal
 * dengan pesan jelas kalau pallet_type belum punya letter_prefix).
 *
 * Format huruf: satu karakter A-Z, EXCLUDE I/O/Q (tertukar dengan angka
 * 1/0 saat dibaca cepat di gudang -- keputusan eksplisit user) --
 * divalidasi di PalletTypeResource::form(), bukan di level DB (unique
 * constraint tetap cukup, format regex hanya perlu di form).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('pallet_types', function (Blueprint $table) {
            $table->string('letter_prefix', 1)->nullable()->unique()->after('nama');
        });
    }

    public function down(): void
    {
        Schema::table('pallet_types', function (Blueprint $table) {
            $table->dropColumn('letter_prefix');
        });
    }
};
