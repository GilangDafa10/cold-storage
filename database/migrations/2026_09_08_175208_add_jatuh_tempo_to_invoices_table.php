<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Review 3 P2 (2026-09-08): "Umur Piutang (Hari)" di Laporan Piutang
     * dulu dihitung dari `periode_akhir` (akhir periode BILLING yang
     * ditagih) -- proxy karena invoice tidak punya field jatuh tempo
     * PEMBAYARAN sama sekali (dua konsep beda: kapan periode tagihan
     * berakhir vs kapan customer harus BAYAR). Reviewer eksternal ketemu
     * INV-260908-0004 tampil Umur Piutang = -22 (`periode_akhir` invoice
     * itu di MASA DEPAN relatif ke hari ini, karena digenerate pakai
     * tanggal acuan yang sengaja dimajukan saat pengujian) -- laporan
     * piutang yang menampilkan angka minus akan langsung dipertanyakan
     * pemilik.
     *
     * Field baru, NULLABLE (bukan NOT NULL) -- invoice lama yang sudah
     * ada TIDAK dipaksa migrasi data massal di sini (lihat
     * InvoiceGenerationService::createInvoiceFromPlan() untuk default
     * value invoice BARU -- `periode_akhir`, zero grace period yang
     * diasumsikan, TIDAK ada konsep "termin pelanggan" di skema Customer
     * saat ini jadi tidak mengarang angka baku). Admin tetap bisa
     * override manual per-invoice lewat form Ubah kalau kesepakatan
     * pembayaran dengan customer itu beda.
     */
    public function up(): void
    {
        Schema::table('invoices', function (Blueprint $table) {
            $table->date('jatuh_tempo')->nullable()->after('periode_akhir');
        });
    }

    public function down(): void
    {
        Schema::table('invoices', function (Blueprint $table) {
            $table->dropColumn('jatuh_tempo');
        });
    }
};
