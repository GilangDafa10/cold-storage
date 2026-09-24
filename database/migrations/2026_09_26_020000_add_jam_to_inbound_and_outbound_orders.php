<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// Billing C6 (KB6): Plug In / Overtime = input JAM per order (desimal),
// menggantikan centang. Order lama yang tercentang dianggap 1 jam.
// Kolom centang lama dibiarkan (tidak dibaca lagi).
return new class extends Migration
{
    public function up(): void
    {
        foreach (['inbound_orders', 'outbound_orders'] as $tabel) {
            Schema::table($tabel, function (Blueprint $table) {
                $table->decimal('plugin_jam', 8, 2)->default(0);
                $table->decimal('overtime_jam', 8, 2)->default(0);
            });

            DB::table($tabel)->where('pakai_plugin', true)->update(['plugin_jam' => 1]);
            DB::table($tabel)->where('pakai_overtime', true)->update(['overtime_jam' => 1]);
        }
    }

    public function down(): void
    {
        foreach (['inbound_orders', 'outbound_orders'] as $tabel) {
            Schema::table($tabel, function (Blueprint $table) {
                $table->dropColumn(['plugin_jam', 'overtime_jam']);
            });
        }
    }
};
