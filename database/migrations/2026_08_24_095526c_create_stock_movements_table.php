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
        Schema::create('stock_movements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('cage_id')->constrained()->restrictOnDelete();
            // IN ditulis Developer A (inbound), OUT ditulis Developer B (pick/
            // gate-out/partial pick), ADJUST untuk koreksi manual. Format baris
            // wajib konsisten lintas A/B (AGENTS-developer-A.md §5, §7 no. 3).
            $table->string('tipe');
            $table->unsignedInteger('dus');
            $table->decimal('net_kg', 10, 2);
            $table->date('tanggal');
            // Referensi polimorfik ringan ke asal transaksi (mis. inbound_order,
            // pick) — dasar Kartu Stock/Movement Log (prd.md §5.5).
            $table->string('ref_type')->nullable();
            $table->unsignedBigInteger('ref_id')->nullable();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamps();

            $table->index(['cage_id', 'tipe']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('stock_movements');
    }
};
