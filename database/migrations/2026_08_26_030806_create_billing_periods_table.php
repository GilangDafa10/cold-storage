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
        Schema::create('billing_periods', function (Blueprint $table) {
            $table->id();
            $table->foreignId('cage_id')->constrained()->restrictOnDelete();
            $table->unsignedInteger('periode_ke');
            $table->date('tgl_mulai');
            $table->date('tgl_selesai');
            $table->decimal('tarif', 12, 2);
            $table->foreignId('invoice_id')->nullable()->constrained()->nullOnDelete();
            $table->string('status')->default('belum_ditagih'); // belum_ditagih|ditagih
            $table->timestamps();

            // Satu cage cuma boleh punya SATU baris per nomor periode --
            // ini yang mencegah "Generate Invoice Bulanan" dijalankan dua
            // kali menagih periode yang sama dua kali (AGENTS-developer-B.md
            // §4 poin 13: periode baru tertagih penuh sekali, bukan berkali-kali).
            $table->unique(['cage_id', 'periode_ke']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('billing_periods');
    }
};
