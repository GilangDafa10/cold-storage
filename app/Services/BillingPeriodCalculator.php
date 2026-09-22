<?php

namespace App\Services;

use Illuminate\Support\Carbon;

/**
 * Revisi P0 Item 3 (2026-09-22, disetujui user): periode billing untuk
 * pricing type `period_based` pindah dari siklus 30-hari-dari-tgl_masuk-cage
 * ke BULAN KALENDER (tgl 1 s.d. akhir bulan) -- kebalikan dari aturan lama
 * (lihat riwayat method periodRange/periodNumberFor/periodsDueAsOf yang
 * dihapus di commit ini, riwayat git). `monthRange()` pakai
 * Carbon::startOfMonth()/endOfMonth() SENGAJA (dulu literal dilarang di
 * sini) -- endOfMonth() otomatis benar untuk panjang bulan berapa pun (28,
 * 29, 30, 31 hari), tidak pernah di-hardcode.
 *
 * Semangat "tidak diprorata" dari aturan lama TETAP dipertahankan dalam
 * bentuk baru: cage yang masuk/keluar di tengah bulan tetap ditagih 1 bulan
 * PENUH untuk bulan itu (lihat isBillableInMonth()), bukan dihitung
 * proporsional dari jumlah hari aktualnya.
 *
 * `daysStored()` (dasar hitungan pricing type `per_event_per_day`) TIDAK
 * disentuh sama sekali -- independen dari konsep periode/bulan, murni
 * selisih tanggal per event stock_movement, tidak terpengaruh revisi ini.
 */
class BillingPeriodCalculator
{
    /**
     * Rentang tanggal 1 bulan kalender penuh yang memuat $month.
     *
     * @return array{start: Carbon, end: Carbon}
     */
    public function monthRange(Carbon $month): array
    {
        return [
            'start' => $month->copy()->startOfMonth(),
            'end' => $month->copy()->endOfMonth(),
        ];
    }

    /**
     * Apakah cage ini harus ditagih untuk bulan $month -- fisiknya ada di
     * gudang pada SEBAGIAN ATAU SELURUH bulan itu (masuk sebelum/pada akhir
     * bulan, DAN belum keluar sebelum awal bulan). Tidak diprorata: masuk
     * tanggal 28 tetap dapat tagihan 1 bulan penuh untuk bulan itu, sama
     * seperti yang masuk tanggal 1 -- konsisten dengan "tidak ada refund"
     * di aturan lama.
     */
    public function isBillableInMonth(Carbon $tglMasuk, Carbon $month, ?Carbon $tglKeluar = null): bool
    {
        $range = $this->monthRange($month);

        if ($tglMasuk->copy()->startOfDay()->greaterThan($range['end'])) {
            return false;
        }

        if ($tglKeluar !== null && $tglKeluar->copy()->startOfDay()->lessThan($range['start'])) {
            return false;
        }

        return true;
    }

    /**
     * Jumlah hari simpan dari tgl_masuk sampai tanggal keluar -- dasar
     * hitungan per_event_per_day (AGENTS-developer-B.md §4 poin 16, literal:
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
