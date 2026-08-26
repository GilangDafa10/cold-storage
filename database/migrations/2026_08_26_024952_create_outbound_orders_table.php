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
        Schema::create('outbound_orders', function (Blueprint $table) {
            $table->id();
            // Format OUT-{YYMMDD}-{4 digit urutan harian}, konsisten dengan
            // konvensi InboundOrder (IN-...) dan Cage ID.
            $table->string('no')->unique();
            $table->foreignId('customer_id')->constrained()->restrictOnDelete();
            $table->date('tanggal');
            $table->string('tujuan')->nullable();
            $table->string('no_kendaraan')->nullable();
            // draft: baru dibuat, belum ada pick list. proses: FIFO sudah
            // jalan, pick list ada, sebagian/semua sedang dipick. selesai:
            // semua baris sudah gate-out. Bukan status cage (RULES.md §7) —
            // ini status order-nya sendiri, sama pola dengan InboundOrder.
            $table->string('status')->default('draft');
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('outbound_orders');
    }
};
