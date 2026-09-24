<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// Revisi Bagian A / A2 (spek 4.4, keputusan K1): kapasitas lokasi NULL =
// tidak dibatasi; lokasi baru default NULL. Nilai lama TIDAK diubah.
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('locations', function (Blueprint $table) {
            $table->unsignedInteger('kapasitas')->nullable()->default(null)->change();
        });
    }

    public function down(): void
    {
        DB::table('locations')->whereNull('kapasitas')->update(['kapasitas' => 1]);

        Schema::table('locations', function (Blueprint $table) {
            $table->unsignedInteger('kapasitas')->nullable(false)->default(1)->change();
        });
    }
};
