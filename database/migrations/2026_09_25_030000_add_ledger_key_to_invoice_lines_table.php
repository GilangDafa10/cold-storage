<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// Billing C4: kunci anti-dobel-tagih tunggal per baris otomatis. Lihat
// App\Services\Billing\LedgerKey. Baris lama di-backfill; bila ada dua baris
// lama yang menghasilkan kunci sama (anomali data) hanya yang pertama diberi
// kunci -- migrasi tidak boleh gagal karena data historis.
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('invoice_lines', function (Blueprint $table) {
            $table->string('ledger_key')->nullable();
        });

        $this->backfill();

        Schema::table('invoice_lines', function (Blueprint $table) {
            $table->unique('ledger_key');
        });
    }

    public function down(): void
    {
        Schema::table('invoice_lines', function (Blueprint $table) {
            $table->dropUnique(['ledger_key']);
            $table->dropColumn('ledger_key');
        });
    }

    private function backfill(): void
    {
        $dipakai = [];

        foreach (DB::table('invoice_lines')->orderBy('id')->get() as $line) {
            $key = match (true) {
                in_array($line->jenis_baris, ['sewa_bulan_penuh', 'sewa_sisa_hari', 'sewa_harian_sisa'], true) && $line->cage_id && $line->periode_awal => 'sewa|cage:'.$line->cage_id.'|'.$line->jenis_baris.'|'.substr((string) $line->periode_awal, 0, 10),
                in_array($line->jenis_baris, ['sewa_harian', 'handling_masuk', 'handling_keluar'], true) && $line->stock_movement_id => 'mv:'.$line->stock_movement_id.'|'.$line->jenis_baris,
                in_array($line->jenis_baris, ['plugin', 'overtime'], true) => $this->orderKey($line),
                default => null,
            };

            if ($key === null || isset($dipakai[$key])) {
                continue;
            }

            $dipakai[$key] = true;
            DB::table('invoice_lines')->where('id', $line->id)->update(['ledger_key' => $key]);
        }
    }

    private function orderKey(object $line): ?string
    {
        $kolom = $line->jenis_baris === 'plugin' ? 'plugin_invoice_line_id' : 'overtime_invoice_line_id';

        foreach (['inbound' => 'inbound_orders', 'outbound' => 'outbound_orders'] as $model => $tabel) {
            if (Schema::hasColumn($tabel, $kolom)) {
                $order = DB::table($tabel)->where($kolom, $line->id)->first();

                if ($order) {
                    return 'order:'.$model.':'.$order->id.'|'.$line->jenis_baris;
                }
            }
        }

        return null;
    }
};
