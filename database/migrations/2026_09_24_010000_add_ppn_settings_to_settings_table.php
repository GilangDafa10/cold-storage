<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * PPN otomatis (revisi P2-3, spek 9.9): PPN = tarif x (faktor DPP x
 * subtotal). Default tarif 12% x 11/12 (efektif 11%). Faktor DPP disimpan
 * sebagai pembilang & penyebut terpisah (11 dan 12), bukan desimal
 * 0.916667, supaya tidak ada galat pembulatan.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('settings', function (Blueprint $table) {
            $table->decimal('ppn_rate', 5, 2)->default(12);
            $table->unsignedInteger('dpp_numerator')->default(11);
            $table->unsignedInteger('dpp_denominator')->default(12);
        });
    }

    public function down(): void
    {
        Schema::table('settings', function (Blueprint $table) {
            $table->dropColumn(['ppn_rate', 'dpp_numerator', 'dpp_denominator']);
        });
    }
};
