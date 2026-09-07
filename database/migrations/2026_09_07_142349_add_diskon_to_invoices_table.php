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
     * Review 2 O9 (2026-09-07, keputusan user: nominal Rp): prd.md §9.2
     * "Admin bisa tambah baris manual (biaya handling, bongkar muat, dll)
     * dan beri diskon" -- diskon-nya sendiri belum pernah ada field-nya,
     * bisa diakali baris manual bernilai negatif tapi itu bukan yang
     * diminta (dan rawan salah input, tercampur dengan baris tagihan
     * sungguhan). Nominal Rp di level invoice, dikurangkan dari subtotal
     * SEBELUM PPN (lihat Invoice::recalculateTotals()).
     */
    public function up(): void
    {
        Schema::table('invoices', function (Blueprint $table) {
            $table->decimal('diskon', 14, 2)->default(0)->after('subtotal');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('invoices', function (Blueprint $table) {
            $table->dropColumn('diskon');
        });
    }
};
