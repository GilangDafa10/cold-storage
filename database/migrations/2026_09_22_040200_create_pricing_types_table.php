<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Revisi P0 Item 4 (2026-09-22, disetujui user): metode tagih pindah dari
 * enum tetap App\RateCardMethod jadi master data yang bisa ditambah admin.
 * `billing_basis` TETAP dibatasi ke dua nilai -- itu bukan formula bebas,
 * cuma diskriminator yang menentukan mesin hitung mana yang jalan di
 * InvoiceGenerationService (cuma ada 2 mesin hitung nyata di kode: periode
 * 30 hari & per-event-per-hari). Admin bebas menambah pricing type BARU
 * (nama/unit/tarif berbeda), tapi tetap harus pilih salah satu dari dua
 * basis ini -- menambah basis ketiga tetap butuh perubahan kode, bukan
 * cuma tambah baris.
 *
 * `minimum_hari`: kolom disiapkan untuk fitur "minimum-hari billing
 * threshold" yang direferensikan di catatan revisi user, TAPI logika
 * penerapannya SENGAJA belum diimplementasikan di P0 ini -- rujukan item
 * di catatan revisi (menyebut "item 9/10") tidak cocok dengan daftar item
 * yang sebenarnya (9=FEFO, 10=Tanda Terima), kemungkinan sisa draft lama.
 * Ditunda sampai speknya jelas, bukan diasumsikan sendiri.
 *
 * `qty_basis` (flat | net_kg): dasar kuantitas yang dikalikan ke tarif --
 * dipisah dari `billing_basis` supaya InvoiceGenerationService tidak perlu
 * menebak dari `unit` (teks bebas yang admin bisa ubah kapan saja, tidak
 * aman dipakai untuk logic dispatch).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pricing_types', function (Blueprint $table) {
            $table->id();
            $table->string('nama');
            $table->string('unit');
            $table->string('billing_basis'); // period_based | per_event_per_day
            $table->string('qty_basis'); // flat | net_kg
            $table->unsignedInteger('minimum_hari')->nullable();
            $table->timestamps();
        });

        // Seed 3 pricing type yang menggantikan App\RateCardMethod lama --
        // label sengaja dipertahankan identik dengan RateCardMethod::label()
        // supaya tidak ada perubahan tampilan yang tidak disengaja di
        // langkah ini (revisi bulan-kalender untuk period_based itu Item 3
        // terpisah, belum dikerjakan di sini).
        DB::table('pricing_types')->insert([
            [
                'nama' => 'Per Palet / Periode 30 Hari',
                'unit' => 'palet/periode',
                'billing_basis' => 'period_based',
                'qty_basis' => 'flat',
                'minimum_hari' => null,
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'nama' => 'Per Kg / Hari',
                'unit' => 'kg/hari',
                'billing_basis' => 'per_event_per_day',
                'qty_basis' => 'net_kg',
                'minimum_hari' => null,
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'nama' => 'Per Kg / Periode 30 Hari',
                'unit' => 'kg/periode',
                'billing_basis' => 'period_based',
                'qty_basis' => 'net_kg',
                'minimum_hari' => null,
                'created_at' => now(),
                'updated_at' => now(),
            ],
        ]);
    }

    public function down(): void
    {
        Schema::dropIfExists('pricing_types');
    }
};
