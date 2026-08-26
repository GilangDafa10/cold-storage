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
        Schema::create('outbound_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('outbound_id')->constrained('outbound_orders')->cascadeOnDelete();
            $table->foreignId('product_id')->constrained()->restrictOnDelete();
            $table->decimal('qty_diminta', 12, 2);
            // dus | kg | ton (prd.md §5.4: "jumlah (dus/kg/ton)"). FIFO/Pick
            // List selalu mengambil per DUS dari cage (cage hanya melacak
            // jumlah_dus_sisa, bukan berat per-dus individual) -- kalau
            // uom bukan 'dus', FifoService konversi ke target dus lewat
            // product.berat_per_dus sebelum memilih cage.
            $table->string('uom')->default('dus');
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('outbound_lines');
    }
};
