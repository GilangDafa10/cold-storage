<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Revisi lanjutan #4 (2026-09-23, acceptance checklist §18): opsi FIFO
 * atau FEFO per customer -- default 'fifo' supaya perilaku existing
 * (semua customer sebelum kolom ini ada) TIDAK berubah sama sekali
 * begitu migration ini jalan. Lihat App\FifoMode & App\Services\FifoService.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('customers', function (Blueprint $table) {
            $table->string('fifo_mode')->default('fifo')->after('biaya_overtime');
        });
    }

    public function down(): void
    {
        Schema::table('customers', function (Blueprint $table) {
            $table->dropColumn('fifo_mode');
        });
    }
};
