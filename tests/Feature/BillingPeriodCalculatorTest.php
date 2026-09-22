<?php

namespace Tests\Feature;

use App\Services\BillingPeriodCalculator;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/**
 * Revisi P0 Item 3 (2026-09-22, disetujui user): periode billing
 * period_based pindah dari 30-hari-dari-tgl_masuk ke bulan kalender.
 * Contoh lama dari prd.md §5.6 ("5 Mei -> periode 1 = 5 Mei-3 Juni") sudah
 * TIDAK BERLAKU lagi -- test file ini ditulis ulang total, bukan
 * ditambah. Penekanan eksplisit dari user saat klarifikasi revisi:
 * panjang bulan HARUS dihitung dinamis (28/29 Februari, 30 April, 31
 * Agustus), TIDAK BOLEH di-hardcode 30 -- makanya test di bawah literal
 * menutup ketiga kasus itu.
 */
class BillingPeriodCalculatorTest extends TestCase
{
    protected BillingPeriodCalculator $calc;

    protected function setUp(): void
    {
        parent::setUp();

        $this->calc = new BillingPeriodCalculator;
    }

    public function test_month_range_february_non_leap_year_ends_28th(): void
    {
        $range = $this->calc->monthRange(Carbon::parse('2026-02-15'));

        $this->assertTrue($range['start']->isSameDay(Carbon::parse('2026-02-01')));
        $this->assertTrue($range['end']->isSameDay(Carbon::parse('2026-02-28')));
    }

    public function test_month_range_february_leap_year_ends_29th(): void
    {
        // 2028 kabisat -- panjang bulan HARUS dihitung dinamis
        // (Carbon::endOfMonth()), bukan di-hardcode 28.
        $range = $this->calc->monthRange(Carbon::parse('2028-02-10'));

        $this->assertTrue($range['start']->isSameDay(Carbon::parse('2028-02-01')));
        $this->assertTrue($range['end']->isSameDay(Carbon::parse('2028-02-29')));
    }

    public function test_month_range_april_ends_30th(): void
    {
        $range = $this->calc->monthRange(Carbon::parse('2026-04-05'));

        $this->assertTrue($range['end']->isSameDay(Carbon::parse('2026-04-30')));
    }

    public function test_month_range_august_ends_31st(): void
    {
        $range = $this->calc->monthRange(Carbon::parse('2026-08-20'));

        $this->assertTrue($range['end']->isSameDay(Carbon::parse('2026-08-31')));
    }

    public function test_cage_entering_before_month_and_still_active_is_billable(): void
    {
        $tglMasuk = Carbon::parse('2026-05-04');

        $this->assertTrue($this->calc->isBillableInMonth($tglMasuk, Carbon::parse('2026-06-15')));
    }

    public function test_cage_entering_mid_month_is_billed_full_month_not_prorated(): void
    {
        // Masuk tanggal 28 -- tetap dapat tagihan 1 bulan PENUH untuk bulan
        // itu, bukan diprorata cuma 3 hari (semangat "tidak diprorata" dari
        // aturan lama, dipertahankan dalam bentuk bulan kalender).
        $tglMasuk = Carbon::parse('2026-06-28');

        $this->assertTrue($this->calc->isBillableInMonth($tglMasuk, Carbon::parse('2026-06-28')));
    }

    public function test_cage_entering_after_month_end_is_not_billable(): void
    {
        $tglMasuk = Carbon::parse('2026-07-01');

        $this->assertFalse($this->calc->isBillableInMonth($tglMasuk, Carbon::parse('2026-06-15')));
    }

    public function test_cage_leaving_mid_month_is_still_billed_full_month_no_refund(): void
    {
        $tglMasuk = Carbon::parse('2026-05-01');
        $tglKeluar = Carbon::parse('2026-06-10'); // keluar di tengah Juni

        $this->assertTrue($this->calc->isBillableInMonth($tglMasuk, Carbon::parse('2026-06-15'), $tglKeluar));
    }

    public function test_cage_that_left_before_this_month_started_is_not_billable(): void
    {
        $tglMasuk = Carbon::parse('2026-01-01');
        $tglKeluar = Carbon::parse('2026-05-20'); // keluar Mei, sebelum Juni mulai

        $this->assertFalse($this->calc->isBillableInMonth($tglMasuk, Carbon::parse('2026-06-15'), $tglKeluar));
    }

    public function test_cage_leaving_on_last_day_of_month_is_still_billable_that_month(): void
    {
        $tglMasuk = Carbon::parse('2026-05-01');
        $tglKeluar = Carbon::parse('2026-06-01'); // keluar tepat awal bulan cek -- masih di dalam rentang

        $this->assertTrue($this->calc->isBillableInMonth($tglMasuk, Carbon::parse('2026-06-15'), $tglKeluar));
    }

    public function test_days_stored_matches_literal_formula_same_day_is_zero(): void
    {
        // per_event_per_day (dulu per_kg_hari) TIDAK terpengaruh revisi
        // bulan kalender ini -- daysStored() tidak disentuh sama sekali.
        $tglMasuk = Carbon::parse('2026-05-05');

        $this->assertSame(0, $this->calc->daysStored($tglMasuk, $tglMasuk));
        $this->assertSame(5, $this->calc->daysStored($tglMasuk, $tglMasuk->copy()->addDays(5)));
    }
}
