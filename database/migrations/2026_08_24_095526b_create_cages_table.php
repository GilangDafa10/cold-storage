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
        Schema::create('cages', function (Blueprint $table) {
            $table->id();
            // Format CG-{YYMMDD}-{4 digit urutan harian}, lihat PROGRESS.md
            // Fase 0 § konvensi kode. Digenerate sistem, bukan input manual.
            $table->string('cage_id')->unique();
            // Isi barcode = cage_id persis (prd.md §6), disimpan terpisah
            // supaya perubahan encoding barcode di masa depan tidak perlu
            // migrasi ulang cage_id.
            $table->string('barcode')->unique();
            $table->foreignId('inbound_id')->constrained('inbound_orders')->restrictOnDelete();
            $table->foreignId('product_id')->constrained()->restrictOnDelete();
            $table->foreignId('customer_id')->constrained()->restrictOnDelete();
            $table->unsignedInteger('jumlah_dus_awal');
            $table->unsignedInteger('jumlah_dus_sisa');
            $table->foreignId('pallet_type_id')->constrained()->restrictOnDelete();
            $table->decimal('gross_kg', 10, 2);
            $table->decimal('tare_kg', 10, 2);
            $table->decimal('net_kg', 10, 2);
            $table->string('lot_no');
            $table->date('expiry_date')->nullable();
            // Nullable — cage PENDING belum punya lokasi sampai putaway sukses
            // (AGENTS-developer-A.md §4.6).
            $table->foreignId('location_id')->nullable()->constrained()->nullOnDelete();
            $table->string('status')->default('PENDING');
            // Kondisi stock (Normal/Hold/Damaged) — diminta di prd.md §5.2.2
            // (input saat penimbangan) & §5.5 (kolom Laporan Stock by
            // Location), tapi tidak tercantum di skema ringkas prd.md §7.
            // Field terpisah dari `status` (lifecycle PENDING/STORED/dst) —
            // BUKAN penambahan nilai baru ke enum status yang dilarang
            // RULES.md §7, ini kolom lain sama sekali.
            $table->string('stock_status')->default('Normal');
            $table->date('tgl_masuk');
            $table->date('tgl_keluar')->nullable();
            $table->timestamps();

            // FIFO dihitung per customer_id+product_id (RULES.md §7) — index
            // gabungan disarankan AGENTS-developer-A.md §10.
            $table->index(['customer_id', 'product_id', 'tgl_masuk']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('cages');
    }
};
