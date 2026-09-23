<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Revisi lanjutan #15 (2026-09-23, disetujui user): sama persis
 * add_plugin_overtime_to_inbound_orders_table -- lihat komentar lengkap
 * di sana. Outbound Order juga bisa pakai Plug In/Overtime sendiri,
 * independen dari Inbound Order (mis. truk jemput di luar jam kerja).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('outbound_orders', function (Blueprint $table) {
            $table->boolean('pakai_plugin')->default(false)->after('status');
            $table->boolean('pakai_overtime')->default(false)->after('pakai_plugin');
            $table->foreignId('plugin_invoice_line_id')->nullable()->after('pakai_overtime')->constrained('invoice_lines')->nullOnDelete();
            $table->foreignId('overtime_invoice_line_id')->nullable()->after('plugin_invoice_line_id')->constrained('invoice_lines')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('outbound_orders', function (Blueprint $table) {
            $table->dropConstrainedForeignId('plugin_invoice_line_id');
            $table->dropConstrainedForeignId('overtime_invoice_line_id');
            $table->dropColumn(['pakai_plugin', 'pakai_overtime']);
        });
    }
};
