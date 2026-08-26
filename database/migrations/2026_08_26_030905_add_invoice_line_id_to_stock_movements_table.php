<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('stock_movements', function (Blueprint $table) {
            // Tidak ada di skema ringkas prd.md §7, tapi wajib: penanda baris
            // OUT mana yang sudah masuk invoice per_kg_hari, supaya generate
            // invoice berikutnya tidak menagih dus/kg yang sama dua kali
            // (AGENTS-developer-B.md §4 poin 16 -- billing per_kg_hari
            // dihitung per baris movement, jadi butuh cara tahu baris mana
            // yang "belum" pernah ditagih).
            $table->foreignId('invoice_line_id')->nullable()->after('user_id')->constrained()->nullOnDelete();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('stock_movements', function (Blueprint $table) {
            $table->dropConstrainedForeignId('invoice_line_id');
        });
    }
};
