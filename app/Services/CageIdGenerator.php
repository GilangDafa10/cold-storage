<?php

namespace App\Services;

use App\Models\Cage;
use Carbon\Carbon;

/**
 * Generate Cage ID unik: CG-{YYMMDD}-{urutan 4 digit, reset harian}.
 * Format dikunci di PROGRESS.md Fase 0 (§ konvensi kode) — JANGAN ubah
 * sepihak, lihat AGENTS-developer-A.md §3 soal dampak ke Developer B
 * (Scan Gate-Out B bergantung pada barcode yang dihasilkan di sini).
 *
 * Isi barcode = Cage ID persis (prd.md §6) — tidak ada value terpisah,
 * simpan string yang sama ke kolom `cage_id` dan `barcode`.
 *
 * Race condition: sequence dihitung dari COUNT cage hari itu, bukan pakai
 * advisory lock DB-specific (supaya tetap portable Postgres/MySQL). Kalau
 * dua proses generate bersamaan dapat sequence yang sama, insert Cage akan
 * gagal kena unique constraint di kolom cage_id — caller WAJIB bungkus
 * create() dalam retry loop pendek (lihat pemakaian di
 * PenimbanganController/Page), jangan asumsikan generate() saja cukup.
 */
class CageIdGenerator
{
    public function generate(?Carbon $date = null): string
    {
        $date = $date ?? now();
        $datePart = $date->format('ymd');

        $count = Cage::where('cage_id', 'like', "CG-{$datePart}-%")->count();
        $sequence = str_pad((string) ($count + 1), 4, '0', STR_PAD_LEFT);

        return "CG-{$datePart}-{$sequence}";
    }
}
