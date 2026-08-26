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
        Schema::create('invoices', function (Blueprint $table) {
            $table->id();
            // Format INV-{YYMMDD}-{4 digit urutan harian}, konsisten dengan
            // InboundOrder/OutboundOrder.
            $table->string('no')->unique();
            $table->foreignId('customer_id')->constrained()->restrictOnDelete();
            $table->date('periode_awal');
            $table->date('periode_akhir');
            // per_palet_periode | per_kg_hari | per_kg_periode -- satu
            // invoice per metode per generate run (customer bisa punya
            // beberapa invoice kalau rate_cards-nya campur beberapa metode).
            $table->string('metode');
            $table->decimal('subtotal', 14, 2)->default(0);
            // PPN 11% -- prd.md §12 pertanyaan terbuka #4, BELUM dijawab
            // pemilik. Default 0 (invoice tanpa pajak) sampai dikonfirmasi;
            // kolom tetap ada supaya tidak perlu migration susulan begitu
            // dikonfirmasi, admin bisa isi manual di invoice individual.
            $table->decimal('ppn', 14, 2)->default(0);
            $table->decimal('total', 14, 2)->default(0);
            $table->string('status')->default('draft'); // draft|terbit|lunas
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('invoices');
    }
};
