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
     * Review 2 Y11 (2026-09-07): "Invoice tidak punya link ke cage/movement
     * yang ditagih -- kalau customer protes tagihan, admin tidak bisa
     * menelusuri dari invoice ke data sumbernya." billing_periods sudah
     * punya cage_id + invoice_id, tapi TIDAK ada cara tahu baris
     * invoice_line MANA yang berasal dari billing_period MANA (satu
     * invoice bisa punya banyak baris & banyak billing_periods sekaligus)
     * -- kolom ini yang menutup celah itu, pola sama persis
     * stock_movements.invoice_line_id yang sudah ada (per_kg_hari).
     */
    public function up(): void
    {
        Schema::table('billing_periods', function (Blueprint $table) {
            $table->foreignId('invoice_line_id')->nullable()->after('invoice_id')->constrained('invoice_lines')->nullOnDelete();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('billing_periods', function (Blueprint $table) {
            $table->dropConstrainedForeignId('invoice_line_id');
        });
    }
};
