<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Revisi lanjutan #15 (2026-09-23, disetujui user): checkbox "Pakai Plug
 * In"/"Pakai Overtime" di form Inbound Order -- begitu order disimpan
 * dengan salah satu tercentang, baris biaya otomatis muncul saat generate
 * invoice (App\Services\InvoiceGenerationService::planPlugInOvertimeLines()).
 * Qty selalu 1 per order (flat fee sekali pakai, disetujui user).
 *
 * `*_invoice_line_id` -- penanda "sudah ditagih", TERPISAH per jenis
 * biaya (satu FK cuma bisa nunjuk ke SATU invoice_line), pola sama
 * persis `stock_movements.handling_invoice_line_id`.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('inbound_orders', function (Blueprint $table) {
            $table->boolean('pakai_plugin')->default(false)->after('status');
            $table->boolean('pakai_overtime')->default(false)->after('pakai_plugin');
            $table->foreignId('plugin_invoice_line_id')->nullable()->after('pakai_overtime')->constrained('invoice_lines')->nullOnDelete();
            $table->foreignId('overtime_invoice_line_id')->nullable()->after('plugin_invoice_line_id')->constrained('invoice_lines')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('inbound_orders', function (Blueprint $table) {
            $table->dropConstrainedForeignId('plugin_invoice_line_id');
            $table->dropConstrainedForeignId('overtime_invoice_line_id');
            $table->dropColumn(['pakai_plugin', 'pakai_overtime']);
        });
    }
};
