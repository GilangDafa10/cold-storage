<?php

namespace App\Services;

use Illuminate\Support\Carbon;

/**
 * Periode billing 30 hari dari tgl_masuk cage -- BUKAN bulan kalender, TIDAK
 * diprorata (RULES.md §7, AGENTS-developer-B.md §4 poin 12-14). JANGAN pakai
 * Carbon::startOfMonth()/endOfMonth() atau logika bulan kalender di sini.
 *
 * Contoh acuan wajib (prd.md §6, dites literal di
 * BillingPeriodCalculatorTest): cage masuk 5 Mei -> periode 1 = 5 Mei-3
 * Juni, periode 2 = 4 Juni-3 Juli, dst. Periode baru langsung tertagih
 * penuh begitu lewat hari ke-30 (bukan hari ke-31) -- tidak diprorata.
 */
class BillingPeriodCalculator
{
    /**
     * Rentang tanggal untuk periode ke-N (1-based) dari suatu tgl_masuk.
     * Periode 1 = tgl_masuk s.d. tgl_masuk+29 hari (30 hari inklusif).
     *
     * @return array{start: Carbon, end: Carbon}
     */
    public function periodRange(Carbon $tglMasuk, int $periodeKe): array
    {
        if ($periodeKe < 1) {
            throw new \InvalidArgumentException('periodeKe harus >= 1');
        }

        $start = $tglMasuk->copy()->startOfDay()->addDays(($periodeKe - 1) * 30);

        return [
            'start' => $start,
            'end' => $start->copy()->addDays(29),
        ];
    }

    /**
     * Periode ke berapa suatu tanggal (mis. hari ini, atau tanggal keluar
     * cage) jatuh, relatif terhadap tgl_masuk. Hari ke-0 s.d. ke-29 = periode
     * 1; hari ke-30 (bukan ke-31) sudah masuk periode 2 -- tidak diprorata.
     */
    public function periodNumberFor(Carbon $tglMasuk, Carbon $asOfDate): int
    {
        $daysElapsed = $tglMasuk->copy()->startOfDay()->diffInDays($asOfDate->copy()->startOfDay());

        if ($daysElapsed < 0) {
            throw new \InvalidArgumentException('asOfDate tidak boleh sebelum tglMasuk');
        }

        return intdiv($daysElapsed, 30) + 1;
    }

    /**
     * Berapa periode yang HARUS ditagih sampai tanggal tertentu (minimum 1
     * periode, prd.md §5.6 tabel baris pertama) -- ini yang dipakai
     * "Generate Invoice Bulanan" untuk tahu berapa banyak baris billing_periods
     * yang perlu dibuat untuk satu cage.
     */
    public function periodsDueAsOf(Carbon $tglMasuk, Carbon $asOfDate): int
    {
        return max(1, $this->periodNumberFor($tglMasuk, $asOfDate));
    }

    /**
     * Jumlah hari simpan dari tgl_masuk sampai tanggal keluar -- dasar
     * hitungan per_kg_hari (AGENTS-developer-B.md §4 poin 16, literal:
     * "berat keluar × (tanggal keluar − tgl_masuk cage) × tarif"). Sengaja
     * selisih polos, TIDAK ditambah 1 -- kalau masuk & keluar hari yang
     * sama, hasilnya 0 hari (Rp0), persis formula tertulis di spec, bukan
     * asumsi "minimum 1 hari" yang tidak disebutkan di mana pun.
     */
    public function daysStored(Carbon $tglMasuk, Carbon $tglKeluar): int
    {
        return $tglMasuk->copy()->startOfDay()->diffInDays($tglKeluar->copy()->startOfDay());
    }
}
