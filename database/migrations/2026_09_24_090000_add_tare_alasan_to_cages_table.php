<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Revisi Bagian B / B1 (spek 5.2, K3): tare boleh diubah manual di
// Penimbangan, dengan ALASAN WAJIB. Alasan disimpan di cage (activity_logs
// tidak punya kolom detail). NULL = tare ikut jenis palet.
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('cages', function (Blueprint $table) {
            $table->string('tare_alasan', 255)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('cages', function (Blueprint $table) {
            $table->dropColumn('tare_alasan');
        });
    }
};
