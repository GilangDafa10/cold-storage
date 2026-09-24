<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// Revisi P3-9 (user, 2026-09-24): bagian nomor Code = kode Cage Asset,
// token {cage} (alias {no} tetap jalan). Hanya ubah format yang masih
// default lama; format kustom user tidak disentuh. Kolom code_no_digits
// dibiarkan (tak dipakai lagi) agar tidak ada migrasi destruktif.
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('settings', function ($table) {
            $table->string('code_format')->default('{tgl}.{sku}.{cage}.{lokasi}.{qty}')->change();
        });

        DB::table('settings')
            ->where('code_format', '{tgl}.{sku}.{no}.{lokasi}.{qty}')
            ->update(['code_format' => '{tgl}.{sku}.{cage}.{lokasi}.{qty}']);
    }

    public function down(): void
    {
        Schema::table('settings', function ($table) {
            $table->string('code_format')->default('{tgl}.{sku}.{no}.{lokasi}.{qty}')->change();
        });

        DB::table('settings')
            ->where('code_format', '{tgl}.{sku}.{cage}.{lokasi}.{qty}')
            ->update(['code_format' => '{tgl}.{sku}.{no}.{lokasi}.{qty}']);
    }
};
