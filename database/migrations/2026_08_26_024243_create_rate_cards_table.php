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
        Schema::create('rate_cards', function (Blueprint $table) {
            $table->id();
            $table->foreignId('customer_id')->constrained()->restrictOnDelete();
            // Nullable = tarif berlaku untuk semua produk customer ini (prd.md
            // §5.1: "opsional per SKU"). Non-null = override tarif per SKU.
            $table->foreignId('product_id')->nullable()->constrained()->nullOnDelete();
            // per_palet_periode | per_kg_hari | per_kg_periode (prd.md §5.6).
            $table->string('metode');
            $table->decimal('tarif', 12, 2);
            $table->decimal('minimum', 12, 2)->default(0);
            $table->decimal('biaya_handling', 12, 2)->default(0);
            $table->timestamps();

            // Kombinasi customer+produk+metode harus unik (satu customer
            // tidak boleh punya dua baris tarif yang ambigu), tapi TIDAK bisa
            // pakai unique index DB biasa: NULL != NULL secara SQL, jadi dua
            // baris product_id=NULL (paling umum, "berlaku semua produk")
            // tidak akan pernah dianggap duplikat oleh index. Divalidasi di
            // RateCardResource::form() (Filament ->unique() dengan
            // modifyRuleUsing) sebagai gantinya.
            $table->index(['customer_id', 'product_id', 'metode']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('rate_cards');
    }
};
