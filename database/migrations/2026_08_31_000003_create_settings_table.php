<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Review #1 T-5 (2026-08-31): identitas perusahaan & margin cetak dulu
 * cuma bisa diatur lewat .env (config/print.php), "belum ada layar setting
 * sungguhan" (komentar di config/print.php sendiri sudah menandai ini
 * sejak awal). Tabel single-row (selalu id=1) -- lihat App\Models\Setting.
 * Nilainya dibaca App\Providers\AppServiceProvider::boot() untuk override
 * config('print.*') di awal request kalau row ini ada, jadi SEMUA PDF yang
 * sudah baca config('print.*') (Label Cage, Tanda Terima, Surat Jalan,
 * Invoice -- sisi A maupun B) otomatis ikut terupdate, tanpa perlu ubah
 * file blade/controller masing-masing satu-satu.
 *
 * SENGAJA TIDAK termasuk "format penomoran dokumen" (mis. IN-YYMMDD-NNNN) --
 * itu langsung dipakai sebagai kontrak keunikan/FIFO di banyak model
 * (Cage ID, Inbound/Outbound Order no), mengubahnya jadi konfigurable
 * berisiko tinggi salah tanpa koordinasi eksplisit, di luar scope perbaikan
 * kop dokumen yang jadi keluhan utama review (D-2/T-5).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('settings', function (Blueprint $table) {
            $table->id();
            $table->string('company_name')->nullable();
            $table->text('company_address')->nullable();
            $table->string('company_npwp')->nullable();
            $table->string('company_phone')->nullable();
            $table->string('company_logo_path')->nullable();
            $table->unsignedInteger('margin_top_mm')->nullable();
            $table->unsignedInteger('margin_right_mm')->nullable();
            $table->unsignedInteger('margin_bottom_mm')->nullable();
            $table->unsignedInteger('margin_left_mm')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('settings');
    }
};
