<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Review 2 O8 (2026-09-07): biaya handling in/out (rate_cards.biaya_handling)
 * mau ditagih otomatis per event (satu kali per stock_movement IN, satu
 * kali per stock_movement OUT) -- perlu kolom penanda "sudah ditagih"
 * TERPISAH dari `invoice_line_id` yang sudah ada, karena kolom itu dipakai
 * metode per_kg_hari untuk menandai baris SEWA pada movement OUT yang
 * sama -- satu FK cuma bisa nunjuk ke SATU invoice_line, tidak bisa
 * dipakai dobel untuk dua baris tagihan berbeda (sewa & handling) pada
 * movement yang sama. Pola sama persis dengan `invoice_line_id`
 * (2026_08_26_030905_add_invoice_line_id_to_stock_movements_table.php).
 */
return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('stock_movements', function (Blueprint $table) {
            $table->foreignId('handling_invoice_line_id')->nullable()->after('invoice_line_id')->constrained('invoice_lines')->nullOnDelete();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('stock_movements', function (Blueprint $table) {
            $table->dropConstrainedForeignId('handling_invoice_line_id');
        });
    }
};
