<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

// Revisi Bagian A / A1 (spek 9.2, 2026-09-24): nama katalog pricing type
// mengikuti istilah spek. id tetap, jadi rate_cards tidak putus; invoices.
// metode adalah snapshot teks, invoice lama tidak diubah. Idempoten: nama
// lama tidak ada -> dilewati; tipe buatan admin tidak disentuh.
return new class extends Migration
{
    private const MAP = [
        // nama lama => [nama baru, unit baru, minimum_hari bila masih NULL]
        'Per Palet / Periode 30 Hari' => ['Storage - Pallet', 'Pallet', null],
        'Per Kg / Hari' => ['Storage - KG Daily', 'KG', 10],
        'Per Kg / Periode 30 Hari' => ['Storage - KG Monthly', 'KG', null],
    ];

    public function up(): void
    {
        foreach (self::MAP as $lama => [$baru, $unit, $minHari]) {
            $row = DB::table('pricing_types')->where('nama', $lama)->first();

            if (! $row || DB::table('pricing_types')->where('nama', $baru)->exists()) {
                continue;
            }

            $update = ['nama' => $baru, 'unit' => $unit, 'updated_at' => now()];

            if ($minHari !== null && $row->minimum_hari === null) {
                $update['minimum_hari'] = $minHari;
            }

            DB::table('pricing_types')->where('id', $row->id)->update($update);
        }
    }

    public function down(): void
    {
        $lama = [
            'Storage - Pallet' => ['Per Palet / Periode 30 Hari', 'palet/periode'],
            'Storage - KG Daily' => ['Per Kg / Hari', 'kg/hari'],
            'Storage - KG Monthly' => ['Per Kg / Periode 30 Hari', 'kg/periode'],
        ];

        foreach ($lama as $baru => [$namaLama, $unitLama]) {
            DB::table('pricing_types')->where('nama', $baru)->update(['nama' => $namaLama, 'unit' => $unitLama, 'updated_at' => now()]);
        }
    }
};
