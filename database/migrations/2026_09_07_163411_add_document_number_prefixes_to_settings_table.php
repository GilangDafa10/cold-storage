<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    /**
     * Review 2 Y4 (2026-09-07): spec §10 "posisi margin, header, dan
     * nomor dokumen dibuat bisa diatur dari halaman setting, jangan
     * di-hardcode" -- margin sudah ada (Review #1 T-5), nomor dokumen
     * belum. Prefix (bagian "IN"/"OUT"/"INV" di depan tanggal+urutan)
     * untuk Inbound Order, Outbound Order, dan Invoice dibuat bisa
     * diatur -- format tanggal+urutan hariannya SENGAJA TETAP
     * (dipakai luas untuk query `where('no', 'like', "{prefix}-{tanggal}-%")`,
     * mengubah strukturnya perlu migrasi data, bukan cuma prefix).
     *
     * Cage ID SENGAJA TIDAK termasuk -- CageIdGenerator eksplisit
     * menandai formatnya "dikunci di PROGRESS.md Fase 0", dipakai
     * sebagai isi barcode yang discan Scan Putaway/Pick/Gate-Out
     * (Developer B bergantung padanya) -- beda kelas risiko dari nomor
     * dokumen administratif biasa, tidak boleh diubah sepihak di sini.
     */
    public function up(): void
    {
        Schema::table('settings', function (Blueprint $table) {
            $table->string('doc_prefix_inbound_order', 10)->nullable()->after('margin_left_mm');
            $table->string('doc_prefix_outbound_order', 10)->nullable()->after('doc_prefix_inbound_order');
            $table->string('doc_prefix_invoice', 10)->nullable()->after('doc_prefix_outbound_order');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('settings', function (Blueprint $table) {
            $table->dropColumn(['doc_prefix_inbound_order', 'doc_prefix_outbound_order', 'doc_prefix_invoice']);
        });
    }
};
