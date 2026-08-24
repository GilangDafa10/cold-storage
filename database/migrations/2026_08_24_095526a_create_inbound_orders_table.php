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
        Schema::create('inbound_orders', function (Blueprint $table) {
            $table->id();
            $table->string('no')->unique();
            $table->foreignId('customer_id')->constrained()->restrictOnDelete();
            $table->string('supplier')->nullable();
            $table->date('tanggal');
            $table->string('container_no')->nullable();
            $table->string('asn_no')->nullable();
            // Estimasi jumlah dus/pallet — input di prd.md §5.2.1 poin 1, tidak
            // ada di daftar field ringkas prd.md §7 tapi diminta di alur fungsional.
            $table->unsignedInteger('estimasi_jumlah')->nullable();
            // draft: order dibuat, belum ada cage. proses: sudah ada cage
            // ditimbang. selesai: semua barang sudah masuk & ditimbang.
            // Bukan bagian dari status cage (PENDING/STORED/dst) di RULES.md §7
            // — ini status order-nya sendiri.
            $table->string('status')->default('draft');
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('inbound_orders');
    }
};
