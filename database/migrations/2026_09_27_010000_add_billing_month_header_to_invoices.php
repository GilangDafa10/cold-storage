<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Billing C7 (R1): satu customer = satu invoice per bulan kalender.
//  - billing_month     : tanggal 1 bulan tagihan
//  - billing_reference : {kode customer}-{YYYYMM} (KB10)
//  - tanggal           : tanggal terbit = HARI TERAKHIR bulan tagihan (28/29/30/31 dinamis)
// UNIQUE (customer_id, billing_month). Invoice lama dibiarkan NULL di ketiganya
// (unique tidak bentrok pada NULL; tanggal lama tetap terbaca lewat created_at).
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('invoices', function (Blueprint $table) {
            $table->date('billing_month')->nullable();
            $table->string('billing_reference')->nullable();
            $table->date('tanggal')->nullable();
            $table->unique(['customer_id', 'billing_month']);
        });
    }

    public function down(): void
    {
        Schema::table('invoices', function (Blueprint $table) {
            $table->dropUnique(['customer_id', 'billing_month']);
            $table->dropColumn(['billing_month', 'billing_reference', 'tanggal']);
        });
    }
};
