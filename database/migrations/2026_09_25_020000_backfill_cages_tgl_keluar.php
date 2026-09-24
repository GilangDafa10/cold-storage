<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

// Billing C2b: `cages.tgl_keluar` tidak pernah diisi aplikasi (hanya seeder),
// jadi cage OUT terus ditagih sewa bulanan. Isi untuk cage OUT yang masih
// kosong: tanggal gate-out (log aktivitas 'outbound.gate_out' pada pick cage
// itu) -> tanggal movement OUT terakhir -> tanggal updated_at. Idempoten:
// hanya menyentuh tgl_keluar yang NULL.
return new class extends Migration
{
    public function up(): void
    {
        $cages = DB::table('cages')->where('status', 'OUT')->whereNull('tgl_keluar')->get(['id', 'updated_at']);

        foreach ($cages as $cage) {
            $tanggal = DB::table('picks')
                ->where('cage_id', $cage->id)
                ->whereNotNull('gateout_at')
                ->max('gateout_at');

            $tanggal ??= DB::table('stock_movements')->where('cage_id', $cage->id)->where('tipe', 'OUT')->max('tanggal');
            $tanggal ??= $cage->updated_at;

            if ($tanggal) {
                DB::table('cages')->where('id', $cage->id)->update(['tgl_keluar' => substr((string) $tanggal, 0, 10)]);
            }
        }
    }

    public function down(): void
    {
        // Data tidak dikembalikan (tgl_keluar yang sudah terisi benar tetap dibiarkan).
    }
};
