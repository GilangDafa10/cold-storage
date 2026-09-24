<?php

namespace App\Services\Billing;

use App\Services\BillingPeriodCalculator;
use Illuminate\Support\Carbon;

/**
 * Billing C3: kalkulator penagihan MURNI -- tidak menulis dan tidak membaca
 * database, hanya mengubah (cage, tarif, bulan tagihan) menjadi baris
 * tagihan. Belum dipakai jalur generate lama (itu C8); di sini hanya
 * diverifikasi terhadap fixture spek 9.3a.
 *
 * Kontrak (R3-R6 rencana Billing v2):
 *  R3  hari dihitung INKLUSIF (tanggal awal dan akhir sama-sama dihitung).
 *  R4  basis harian, dibatasi pada bulan tagihan:
 *        awal = max(awal bulan, tgl_masuk)
 *        satu baris per kejadian keluar di bulan itu:
 *          kg keluar x hari(awal -> tanggal keluar) x tarif,
 *          hari = max(hari, minimum_hari)                  [per baris, KB2]
 *        satu baris untuk kg yang masih tersimpan di akhir bulan:
 *          kg sisa x hari(awal -> akhir bulan) x tarif     [tanpa minimum, R5]
 *      Kg sisa = kg masuk - semua keluar s.d. akhir bulan (riwayat, bukan
 *      cage.net_kg terkini).
 *  R5  minimum hari HANYA basis harian.
 *  R6  basis bulanan: bulan penuh rolling dari tgl_masuk + sisa hari
 *      (tarif/30), dengan kursor `cursor` (tgl_tertagih_sampai) -- logika
 *      tanggalnya tetap BillingPeriodCalculator::billableMonthsAndDays().
 *      Kg untuk qty per-kg diambil pada AKHIR rentang yang ditagih.
 *  rate_cards.minimum (nominal) tetap berlaku per baris "bulan penuh" dan
 *  per baris keluar harian; TIDAK pada baris sisa (bukan event tagih).
 */
class BillingCalculator
{
    public const DEFAULT_MINIMUM_HARI = 10;

    public function __construct(protected BillingPeriodCalculator $periods) {}

    /**
     * @return array<int, BillingLine>
     */
    public function calculate(CageBillingInput $cage, BillingRate $rate, Carbon $month): array
    {
        return match ($rate->basis) {
            BillingRate::BASIS_DAY => $this->daily($cage, $rate, $month),
            BillingRate::BASIS_MONTH => $this->monthly($cage, $rate, $month),
            default => throw new \LogicException("Basis '{$rate->basis}' belum didukung BillingCalculator (Transaction = Billing C6)."),
        };
    }

    /** Hari inklusif antara dua tanggal (awal dan akhir sama-sama dihitung). */
    public function daysInclusive(Carbon $from, Carbon $to): int
    {
        return (int) $from->copy()->startOfDay()->diffInDays($to->copy()->startOfDay()) + 1;
    }

    /**
     * @return array<int, BillingLine>
     */
    protected function daily(CageBillingInput $cage, BillingRate $rate, Carbon $month): array
    {
        $range = $this->periods->monthRange($month->copy());
        $tglMasuk = $cage->tglMasuk->copy()->startOfDay();

        if ($tglMasuk->greaterThan($range['end'])) {
            return []; // belum masuk pada bulan ini
        }

        $awal = $tglMasuk->greaterThan($range['start']) ? $tglMasuk : $range['start']->copy();
        $minimumHari = $rate->minimumHari ?? self::DEFAULT_MINIMUM_HARI;
        $lines = [];

        $exits = collect($cage->exits)
            ->reject(fn (ExitEvent $e) => $e->alreadyBilled)
            ->filter(fn (ExitEvent $e) => $e->tanggal->copy()->startOfDay()->betweenIncluded($range['start'], $range['end']))
            ->sortBy(fn (ExitEvent $e) => $e->tanggal->timestamp);

        foreach ($exits as $exit) {
            $tanggal = $exit->tanggal->copy()->startOfDay();
            $hariAktual = $this->daysInclusive($awal, $tanggal->greaterThan($awal) ? $tanggal : $awal);
            $hari = max($hariAktual, $minimumHari);
            $jumlah = max(round($exit->kg * $hari * $rate->tarif, 2), $rate->minimumNominal);

            $lines[] = new BillingLine(
                jenisBaris: BillingLine::SEWA_HARIAN,
                tanggal: $tanggal,
                periodeAwal: $awal->copy(),
                periodeAkhir: $tanggal,
                kg: $exit->kg,
                hari: $hari,
                qty: $exit->kg,
                satuan: 'kg',
                tarif: $rate->tarif,
                jumlah: $jumlah,
                deskripsi: "Keluar {$cage->palletNo} — {$exit->kg} kg × {$hari} hari (tgl keluar {$tanggal->format('d/m/Y')})",
                movementId: $exit->movementId,
                referensi: $exit->referensi,
            );
        }

        $kgSisa = $cage->kgAt($range['end']);

        if ($kgSisa > 0) {
            $hari = $this->daysInclusive($awal, $range['end']);

            $lines[] = new BillingLine(
                jenisBaris: BillingLine::SEWA_HARIAN_SISA,
                tanggal: $range['end']->copy(),
                periodeAwal: $awal->copy(),
                periodeAkhir: $range['end']->copy(),
                kg: $kgSisa,
                hari: $hari,
                qty: $kgSisa,
                satuan: 'kg',
                tarif: $rate->tarif,
                jumlah: round($kgSisa * $hari * $rate->tarif, 2),
                deskripsi: "Simpan {$cage->palletNo} — {$kgSisa} kg × {$hari} hari ({$awal->format('d/m/Y')}–{$range['end']->format('d/m/Y')})",
            );
        }

        return $lines;
    }

    /**
     * @return array<int, BillingLine>
     */
    protected function monthly(CageBillingInput $cage, BillingRate $rate, Carbon $month): array
    {
        $range = $this->periods->monthRange($month->copy());
        $tglMasuk = $cage->tglMasuk->copy()->startOfDay();

        $effectiveEnd = $cage->tglKeluar
            ? $cage->tglKeluar->copy()->startOfDay()->min($range['end'])
            : $range['end']->copy();

        $billedUntil = $cage->cursor
            ? $cage->cursor->copy()->startOfDay()
            : $tglMasuk->copy()->subDay();

        if ($effectiveEnd->lessThanOrEqualTo($billedUntil)) {
            return [];
        }

        $result = $this->periods->billableMonthsAndDays($tglMasuk, $billedUntil, $effectiveEnd);
        $perKg = $rate->qtyBasis === 'net_kg';
        $lines = [];

        if ($result['months'] > 0) {
            $kg = $perKg ? $cage->kgAt($result['monthsEnd']) : 0.0;
            $qtyBase = $perKg ? $kg : 1.0;
            $jumlah = max(round($qtyBase * $rate->tarif * $result['months'], 2), $rate->minimumNominal);

            $lines[] = new BillingLine(
                jenisBaris: BillingLine::SEWA_BULAN_PENUH,
                tanggal: $result['monthsEnd']->copy(),
                periodeAwal: $result['monthsStart']->copy(),
                periodeAkhir: $result['monthsEnd']->copy(),
                kg: $kg,
                hari: null,
                qty: $qtyBase * $result['months'],
                satuan: $perKg ? 'kg' : 'bulan',
                tarif: $rate->tarif,
                jumlah: $jumlah,
                deskripsi: "Sewa {$cage->palletNo} — {$rate->pricingTypeNama} — {$result['months']} bulan penuh ({$result['monthsStart']->format('d/m/Y')}–{$result['monthsEnd']->format('d/m/Y')})",
                newCursor: $result['newCursor']->copy(),
            );
        }

        if ($result['remainderDays'] > 0) {
            $kg = $perKg ? $cage->kgAt($result['remainderEnd']) : 0.0;
            $qtyBase = $perKg ? $kg : 1.0;
            $tarifHarian = $rate->tarif / 30;

            $lines[] = new BillingLine(
                jenisBaris: BillingLine::SEWA_SISA_HARI,
                tanggal: $result['remainderEnd']->copy(),
                periodeAwal: $result['remainderStart']->copy(),
                periodeAkhir: $result['remainderEnd']->copy(),
                kg: $kg,
                hari: $result['remainderDays'],
                qty: $qtyBase * $result['remainderDays'],
                satuan: $perKg ? 'kg' : 'hari',
                tarif: $tarifHarian,
                // Sisa hari TANPA minimum apa pun (R5): bukan event tagih.
                jumlah: round($qtyBase * $tarifHarian * $result['remainderDays'], 2),
                deskripsi: "Sewa {$cage->palletNo} — {$rate->pricingTypeNama} — sisa {$result['remainderDays']} hari ({$result['remainderStart']->format('d/m/Y')}–{$result['remainderEnd']->format('d/m/Y')})",
                newCursor: $result['newCursor']->copy(),
            );
        }

        return $lines;
    }
}
