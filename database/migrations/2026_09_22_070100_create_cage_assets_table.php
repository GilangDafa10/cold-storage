<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Revisi P0 Item 1 (2026-09-22, disetujui user): Cage ID jadi identitas
 * ASET FISIK PERMANEN -- dipisah dari isi/stok (tabel `cages`, yang
 * TETAP ada, artinya berubah jadi "1 baris = 1 siklus isi cage", bukan
 * lagi "1 baris = 1 identitas cage"). Nama tabel `cage_assets` dipakai
 * persis istilah yang dipakai user sendiri saat revisi.
 *
 * `kode` format "{huruf}-{4 digit}" (mis. A-0001) -- huruf = kode jenis
 * palet (pallet_types.letter_prefix), 4 digit = nomor urut PER HURUF
 * (reset per pallet_type, bukan global), nol di depan. Permanen, dibuat
 * SEKALI saat registrasi aset (lewat CageAssetIdGenerator), TIDAK dibuat
 * ulang tiap inbound seperti Cage ID lama.
 *
 * `barcode` kolom TERPISAH dari `kode` (sama nilai persis saat ini) --
 * konvensi yang sama dengan `cages.barcode` lama: supaya ganti encoding
 * barcode di masa depan tidak perlu migrasi ulang `kode`.
 *
 * `nomor_lama` -- untuk traceability migrasi data fisik: nomor Excel
 * lama (001-019 dst) yang dipetakan ke `kode` baru saat instalasi.
 * Nullable -- aset yang dibuat baru (generate massal) tidak punya nomor
 * lama.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cage_assets', function (Blueprint $table) {
            $table->id();
            $table->string('kode')->unique();
            $table->string('barcode')->unique();
            $table->foreignId('pallet_type_id')->constrained()->restrictOnDelete();
            $table->string('nomor_lama')->nullable();
            $table->timestamps();

            $table->index('pallet_type_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cage_assets');
    }
};
