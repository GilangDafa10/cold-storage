<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Revisi P0 Item 1 (2026-09-22, disetujui user): identitas cage (`cage_id`,
 * `barcode`) pindah dari `cages` (yang sekarang murni "isi/stok", 1 baris
 * per siklus inbound-ke-outbound) ke `cage_assets` (aset fisik permanen,
 * lihat migration create_cage_assets_table). `cage_asset_id` FK yang
 * menggantikannya.
 *
 * `cage_asset_id` NULLABLE di level DB (pola sama dengan `location_id` di
 * tabel ini -- "PENDING cage belum py lokasi") -- tapi WAJIB diisi di
 * level aplikasi (Penimbangan selalu set ini, tidak ada jalur lain yang
 * bikin baris `cages`). Nullable murni supaya migrasi ini tidak gagal
 * kalau dijalankan di database yang masih ada baris `cages` lama dari
 * format cage_id sebelumnya (CG-YYMMDD-NNNN, format berbeda total dari
 * cage_assets.kode yang baru, TIDAK bisa di-backfill otomatis) -- baris
 * lama itu akan kehilangan cage_asset_id-nya (orphan, masih bisa dibaca
 * datanya, cuma tidak ter-link ke aset), TIDAK ADA cara migrasi otomatis
 * yang aman untuk data DEMO ini. Kalau dijalankan di database yang cuma
 * berisi data demo (kondisi saat ini), reseed ulang (`DemoSeeder`, sudah
 * disesuaikan alur barunya) adalah langkah yang diharapkan setelah
 * migration ini, bukan bug.
 *
 * Index & unique constraint lama untuk cage_id/barcode HARUS di-drop dulu
 * sebelum kolomnya sendiri bisa dihapus (SQLite menolak DROP COLUMN kalau
 * masih dipakai index -- pola sama persis beberapa migration P0 sebelumnya
 * hari ini).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('cages', function (Blueprint $table) {
            $table->foreignId('cage_asset_id')->nullable()->after('id')->constrained('cage_assets')->restrictOnDelete();
        });

        Schema::table('cages', function (Blueprint $table) {
            $table->dropUnique(['cage_id']);
            $table->dropUnique(['barcode']);
            $table->dropColumn(['cage_id', 'barcode']);
        });
    }

    public function down(): void
    {
        Schema::table('cages', function (Blueprint $table) {
            $table->string('cage_id')->nullable()->after('cage_asset_id');
            $table->string('barcode')->nullable()->after('cage_id');
        });

        Schema::table('cages', function (Blueprint $table) {
            $table->dropConstrainedForeignId('cage_asset_id');
        });
    }
};
