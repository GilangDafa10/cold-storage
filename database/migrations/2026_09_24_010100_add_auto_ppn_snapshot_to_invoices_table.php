<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * PPN otomatis (revisi P2-3): tarif & faktor DPP di-SNAPSHOT per invoice
 * supaya mengubah Pengaturan tidak pernah menggeser nominal invoice yang
 * sudah ada (recalculateTotals() dipanggil tiap baris/diskon berubah,
 * termasuk pada invoice terbit/lunas). `ppn_auto` default false: invoice
 * lama tetap PPN manual apa adanya, TIDAK dihitung ulang otomatis.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('invoices', function (Blueprint $table) {
            $table->boolean('ppn_auto')->default(false);
            $table->decimal('ppn_rate', 5, 2)->nullable();
            $table->unsignedInteger('dpp_numerator')->nullable();
            $table->unsignedInteger('dpp_denominator')->nullable();
            $table->decimal('dpp', 14, 2)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('invoices', function (Blueprint $table) {
            $table->dropColumn(['ppn_auto', 'ppn_rate', 'dpp_numerator', 'dpp_denominator', 'dpp']);
        });
    }
};
