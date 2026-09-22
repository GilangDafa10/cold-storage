<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Revisi P0 Item 3 Gap 2 (2026-09-22, spec v1.8 §9.4, disetujui user):
 * cursor "sudah ditagih (period_based) sampai tanggal berapa" per cage --
 * dipakai BillingPeriodCalculator::billableMonthsAndDays() supaya tidak
 * ada hari yang tertagih dua kali atau terlewat lintas beberapa kali
 * generate invoice. Diletakkan di `cages` (bukan `billing_periods`) --
 * ini state mutable yang berjalan terus per cage, konsisten dengan kolom
 * cage lain seperti `jumlah_dus_sisa`/`location_id`, bukan catatan
 * historis (yang sudah ada di `billing_periods` sebagai ledger).
 *
 * Backfill: cage yang SUDAH punya baris `billing_periods` dari algoritma
 * lama (calendar-aligned, versi awal Item 3 -- live untuk demo BNS/CGS
 * sebelum Gap 2 ini) di-set `tgl_tertagih_sampai = MAX(tgl_selesai)` per
 * cage, supaya transisi ke algoritma rolling baru tidak menagih ulang
 * bulan yang sudah tertagih di bawah aturan lama.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('cages', function (Blueprint $table) {
            $table->date('tgl_tertagih_sampai')->nullable()->after('tgl_keluar');
        });

        $latestBilled = DB::table('billing_periods')
            ->selectRaw('cage_id, MAX(tgl_selesai) as tgl_selesai')
            ->groupBy('cage_id')
            ->get();

        foreach ($latestBilled as $row) {
            DB::table('cages')->where('id', $row->cage_id)->update(['tgl_tertagih_sampai' => $row->tgl_selesai]);
        }
    }

    public function down(): void
    {
        Schema::table('cages', function (Blueprint $table) {
            $table->dropColumn('tgl_tertagih_sampai');
        });
    }
};
