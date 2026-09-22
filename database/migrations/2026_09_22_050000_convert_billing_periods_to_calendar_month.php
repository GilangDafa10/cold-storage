<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Revisi P0 Item 3 (2026-09-22): `periode_ke` (sequence relatif ke
 * tgl_masuk cage, mis. "periode ke-3") sudah tidak relevan begitu
 * BillingPeriodCalculator pindah ke bulan kalender -- `tgl_mulai` sendiri
 * (sekarang selalu awal bulan kalender) sudah cukup unik untuk
 * mengidentifikasi "cage X sudah ditagih untuk bulan Y", jadi unique
 * constraint pindah dari (cage_id, periode_ke) ke (cage_id, tgl_mulai).
 *
 * Index lama harus di-drop dulu sebelum kolomnya sendiri bisa dihapus
 * (SQLite menolak DROP COLUMN kalau masih dipakai index/unique
 * constraint -- pola sama persis migration add_pricing_type_id_to_rate_cards_table).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('billing_periods', function (Blueprint $table) {
            $table->dropUnique(['cage_id', 'periode_ke']);
            $table->dropColumn('periode_ke');
            $table->unique(['cage_id', 'tgl_mulai']);
        });
    }

    public function down(): void
    {
        Schema::table('billing_periods', function (Blueprint $table) {
            $table->dropUnique(['cage_id', 'tgl_mulai']);
            $table->unsignedInteger('periode_ke')->default(1)->after('cage_id');
            $table->unique(['cage_id', 'periode_ke']);
        });
    }
};
