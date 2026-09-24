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
     * Rentang tanggal 1 bulan kalender penuh yang memuat $month. `end`
     * SENGAJA dinormalisasi ke startOfDay() (00:00:00), bukan endOfMonth()
     * bawaan Carbon (23:59:59.999999) -- semua kolom tanggal lain yang
     * dibandingkan terhadap ini (tgl_masuk, tgl_keluar, tgl_tertagih_sampai)
     * selalu jam 00:00:00 (DATE cast), jadi konsistensi ini penting supaya
     * perbandingan `lessThanOrEqualTo`/`equalTo` di billableMonthsAndDays()
     * & pemanggilnya tidak meleset gara-gara komponen jam yang beda.
     *
     * @return array{start: Carbon, end: Carbon}
     */
    public function monthRange(Carbon $month): array
    {
        return [
            'start' => $month->copy()->startOfMonth(),
            'end' => $month->copy()->endOfMonth()->startOfDay(),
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
     * Revisi P0 Item 3 Gap 2 (2026-09-22, spec v1.8 §9.4, disetujui user):
     * "bulan penuh" untuk pricing type `period_based` dihitung ROLLING dari
     * `tgl_masuk` cage (mis. masuk 10 Mei -> bulan ke-1 = 10 Mei s.d. 9
     * Juni), BUKAN align ke tanggal 1 kalender seperti `isBillableInMonth()`
     * di atas (method itu TIDAK dihapus -- masih valid untuk keperluan lain
     * -- tapi TIDAK LAGI dipakai untuk menentukan JUMLAH tagihan
     * period_based, lihat BillingCalculator::monthly() yang memanggil method ini).
     *
     * $billedUntilInclusive = hari TERAKHIR yang SUDAH tertagih (inklusif) --
     * dari cages.tgl_tertagih_sampai, atau tgl_masuk-1 hari kalau cage ini
     * belum pernah ditagih period_based sama sekali.
     *
     * Invarian PALING PENTING: idempoten, tidak pernah menagih hari yang
     * sama dua kali atau melewatkan hari, TERLEPAS dari kapan/seberapa
     * sering generateForCustomer() dipanggil. Sebuah bulan anchor CUMA
     * boleh ditagih sebagai 1 lump sum kalau BELUM TERSENTUH SAMA SEKALI
     * ($billedUntilInclusive persis di hari sebelum bulan itu mulai) DAN
     * muat penuh dalam rentang yang sedang ditagih sekarang. Kalau tidak
     * (baik karena sebagian harinya sudah tertagih harian sebelumnya,
     * maupun karena bulan itu belum selesai penuh sampai $effectiveEnd),
     * baris hari-per-hari (remainder) HANYA mengisi sampai akhir bulan
     * anchor yang sedang "terbuka" itu -- TIDAK PERNAH meloncat masuk ke
     * bulan anchor berikutnya, supaya bulan berikutnya tetap "bersih"
     * (berpeluang jadi lump sum sendiri di run berikutnya kalau muat).
     * Loop mengulang sampai cursor mencapai $effectiveEnd, jadi satu run
     * bisa menghasilkan kombinasi beberapa bulan lump-sum + remainder.
     *
     * Konsekuensi yang perlu diketahui: karena "Generate Invoice Bulanan"
     * (Item 3) dipicu di batas BULAN KALENDER, sementara bulan anchor di
     * sini rolling dari tgl_masuk cage (nyaris tidak pernah pas sama),
     * dalam praktiknya cuma bulan PERTAMA yang biasanya kena lump sum
     * bersih -- bulan-bulan berikutnya untuk cage yang sama umumnya jatuh
     * sebagai beberapa segmen remainder harian (jumlah akhirnya tetap
     * benar & tidak dobel/terlewat, cuma presentasinya multi-baris harian,
     * bukan 1 baris "1 bulan"). Ini konsekuensi struktural dari kombinasi
     * dua aturan yang disetujui terpisah (cadence bulanan-kalender dari
     * Item 3 + anchor rolling dari Gap 2 ini), bukan bug -- didokumentasikan
     * di PROGRESS.md untuk keputusan lanjutan kalau perlu diubah nanti.
     *
     * @return array{months: int, remainderDays: int, newCursor: Carbon}
     */
    public function billableMonthsAndDays(Carbon $tglMasuk, Carbon $billedUntilInclusive, Carbon $effectiveEnd): array
    {
        $tglMasuk = $tglMasuk->copy()->startOfDay();
        $cursor = $billedUntilInclusive->copy()->startOfDay();
        $effectiveEnd = $effectiveEnd->copy()->startOfDay();
        $months = 0;
        $remainderDays = 0;
        $monthsStart = null;
        $monthsEnd = null;
        $remainderStart = null;
        $remainderEnd = null;

        while ($cursor->lessThan($effectiveEnd)) {
            // Bulan anchor (k, 0-based) yang mulai tepat setelah cursor --
            // ini kandidat untuk lump-sum kalau memang belum tersentuh.
            $k = 0;
            while ($tglMasuk->copy()->addMonthsNoOverflow($k)->lessThanOrEqualTo($cursor)) {
                $k++;
            }
            $monthStart = $tglMasuk->copy()->addMonthsNoOverflow($k);
            $monthEnd = $monthStart->copy()->addMonthNoOverflow()->subDay();

            if ($cursor->copy()->addDay()->equalTo($monthStart) && $monthEnd->lessThanOrEqualTo($effectiveEnd)) {
                // Bulan ini belum tersentuh sama sekali DAN muat penuh --
                // lump-sum, cursor maju ke akhir bulan ini, ulangi loop
                // (siapa tahu bulan berikutnya juga muat).
                $monthsStart ??= $monthStart->copy();
                $months++;
                $cursor = $monthEnd;
                $monthsEnd = $monthEnd->copy();

                continue;
            }

            // Tidak bisa lump-sum bulan ini sekarang (sudah pecah, atau
            // belum selesai penuh) -- isi harian, TAPI dibatasi sampai
            // akhir bulan anchor yang sedang terbuka ini saja (bukan
            // effectiveEnd langsung), supaya tidak "memakan" sebagian hari
            // bulan berikutnya yang seharusnya masih bisa jadi lump-sum
            // bersih nanti.
            $cap = $monthEnd->lessThan($effectiveEnd) ? $monthEnd : $effectiveEnd;
            $remainderStart ??= $cursor->copy()->addDay();
            $remainderDays += (int) $cursor->diffInDays($cap);
            $cursor = $cap;
            $remainderEnd = $cap->copy();
        }

        return [
            'months' => $months,
            'monthsStart' => $monthsStart,
            'monthsEnd' => $monthsEnd,
            'remainderDays' => $remainderDays,
            'remainderStart' => $remainderStart,
            'remainderEnd' => $remainderEnd,
            'newCursor' => $cursor,
        ];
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
