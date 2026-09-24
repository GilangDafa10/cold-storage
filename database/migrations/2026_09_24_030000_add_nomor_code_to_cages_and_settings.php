<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Revisi P3-9 (spek 5.5): "Code" otomatis tanggal.SKU.no palet.lokasi.qty
// (contoh 18/8/2026.HQ 45.001.4K.35). Dibuat saat putaway, dibekukan.
// code_tanggal + code_urut = penomoran urut per hari (semua customer),
// unik supaya tidak ada nomor kembar.
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('cages', function (Blueprint $table) {
            $table->string('nomor_code')->nullable()->index();
            $table->date('code_tanggal')->nullable();
            $table->unsignedInteger('code_urut')->nullable();
            $table->unique(['code_tanggal', 'code_urut']);
        });

        Schema::table('settings', function (Blueprint $table) {
            $table->string('code_format')->default('{tgl}.{sku}.{no}.{lokasi}.{qty}');
            $table->string('code_date_format')->default('j/n/Y');
            $table->unsignedTinyInteger('code_no_digits')->default(3);
        });
    }

    public function down(): void
    {
        Schema::table('cages', function (Blueprint $table) {
            $table->dropUnique(['code_tanggal', 'code_urut']);
            $table->dropIndex(['nomor_code']);
            $table->dropColumn(['nomor_code', 'code_tanggal', 'code_urut']);
        });

        Schema::table('settings', function (Blueprint $table) {
            $table->dropColumn(['code_format', 'code_date_format', 'code_no_digits']);
        });
    }
};
