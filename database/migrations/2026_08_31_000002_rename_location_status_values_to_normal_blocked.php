<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Review #1 D-6 (2026-08-31): Master Lokasi menampilkan status "aktif"
 * untuk semua lokasi, sementara prd.md §4.4 mendefinisikan tiga state:
 * kosong / terisi / blocked. "aktif" menggabungkan dua hal berbeda --
 * apakah lokasi ini dipakai dalam sistem (dulu aktif/nonaktif) vs apakah
 * sedang terisi (baru kelihatan dari jumlah cage di lokasi itu).
 *
 * "kosong"/"terisi" sudah bisa DIHITUNG dari okupansi cage (lihat
 * Location::occupyingCages(), sudah dipakai LaporanOkupansi) -- bukan
 * sesuatu yang perlu disimpan manual. Yang perlu jadi field manual
 * sungguhan cuma satu bit: apakah lokasi ini BOLEH dipakai sama sekali
 * (rusak/maintenance) atau tidak. Migration ini rename nilai kolom yang
 * sudah ada (bukan tambah kolom baru) supaya nama-nya tidak lagi
 * ambigu dengan konsep "terisi": aktif -> normal, nonaktif -> blocked.
 * Status "kosong"/"terisi" dihitung on-the-fly di Location::occupancyStatus()
 * dari kombinasi status ini + jumlah cage yang menempati.
 */
return new class extends Migration
{
    // Kolom `status` TIDAK diubah tipe/default-nya lewat Schema::change()
    // (butuh doctrine/dbal, tidak ada di composer.json project ini) --
    // cukup rename nilai datanya. Default 'normal' untuk baris baru sudah
    // dijamin di level aplikasi (LocationResource form ->default('normal')),
    // bukan di level kolom DB.
    public function up(): void
    {
        DB::table('locations')->where('status', 'aktif')->update(['status' => 'normal']);
        DB::table('locations')->where('status', 'nonaktif')->update(['status' => 'blocked']);
    }

    public function down(): void
    {
        DB::table('locations')->where('status', 'normal')->update(['status' => 'aktif']);
        DB::table('locations')->where('status', 'blocked')->update(['status' => 'nonaktif']);
    }
};
