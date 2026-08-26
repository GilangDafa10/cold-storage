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
        Schema::create('picks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('outbound_id')->constrained('outbound_orders')->restrictOnDelete();
            // Tidak ada di skema ringkas prd.md §7, tapi wajib: tanpa ini,
            // FifoService tidak bisa tahu pasti pick ini punya baris SKU yang
            // mana kalau satu order punya >1 baris produk yang sama (jadi
            // regenerate pick list bisa dobel-alokasi -- lihat FifoServiceTest).
            $table->foreignId('outbound_line_id')->constrained('outbound_lines')->cascadeOnDelete();
            $table->foreignId('cage_id')->constrained()->restrictOnDelete();
            // Rencana dari FIFO (dus penuh, atau sisa dari cage terakhir kalau
            // partial). Aktual diisi driver saat scan (prd.md §5.4.1).
            $table->unsignedInteger('dus_rencana');
            $table->unsignedInteger('dus_aktual')->nullable();
            $table->decimal('net_kg_keluar', 10, 2)->nullable();
            // Cage sisa hasil timbang ulang partial pick (nullable -- cuma
            // terisi kalau baris ini partial, bukan ambil cage penuh).
            $table->decimal('gross_kg_sisa', 10, 2)->nullable();
            $table->decimal('net_kg_sisa', 10, 2)->nullable();
            $table->foreignId('picked_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('picked_at')->nullable();
            $table->foreignId('gateout_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('gateout_at')->nullable();
            // Wajib diisi kalau admin override baris FIFO (ganti cage lain
            // manual) -- prd.md §5.4 poin 3.
            $table->string('alasan_override')->nullable();
            $table->timestamps();

            $table->index(['outbound_id']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('picks');
    }
};
