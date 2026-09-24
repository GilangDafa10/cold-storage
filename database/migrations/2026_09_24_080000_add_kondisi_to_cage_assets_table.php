<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Revisi Bagian A / A3 (spek 4.3b, K2): kondisi fisik cage asset
// Baik / Rusak / Perbaikan. Data lama = Baik.
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('cage_assets', function (Blueprint $table) {
            $table->string('kondisi')->default('baik');
        });
    }

    public function down(): void
    {
        Schema::table('cage_assets', function (Blueprint $table) {
            $table->dropColumn('kondisi');
        });
    }
};
