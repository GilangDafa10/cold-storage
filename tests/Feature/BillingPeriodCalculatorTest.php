<?php

namespace Tests\Feature;

use App\Services\BillingPeriodCalculator;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/**
 * Wajib ada test eksplisit untuk logika periode 30 hari (AGENTS-developer-B.md
 * §13, RULES.md §7) -- ini logika paling gampang salah & paling kritis untuk
 * billing. Contoh dari prd.md §6 dites literal, bukan cuma diasumsikan benar
 * dari baca kode.
 */
class BillingPeriodCalculatorTest extends TestCase
{
    protected BillingPeriodCalculator $calc;

    protected function setUp(): void
    {
        parent::setUp();

        $this->calc = new BillingPeriodCalculator;
    }

    public function test_prd_example_5_may_period_1_is_5_may_to_3_june(): void
    {
        $tglMasuk = Carbon::parse('2026-05-05');

        $range = $this->calc->periodRange($tglMasuk, 1);

        $this->assertTrue($range['start']->isSameDay(Carbon::parse('2026-05-05')));
        $this->assertTrue($range['end']->isSameDay(Carbon::parse('2026-06-03')));
    }

    public function test_prd_example_5_may_period_2_is_4_june_to_3_july(): void
    {
        $tglMasuk = Carbon::parse('2026-05-05');

        $range = $this->calc->periodRange($tglMasuk, 2);

        $this->assertTrue($range['start']->isSameDay(Carbon::parse('2026-06-04')));
        $this->assertTrue($range['end']->isSameDay(Carbon::parse('2026-07-03')));
    }

    public function test_period_uses_30_day_blocks_not_calendar_months(): void
    {
        // Cage masuk 31 Januari -- kalau pakai bulan kalender ini akan
        // rancu (Februari cuma 28/29 hari). Periode 30 hari murni harus
        // tetap konsisten: periode 1 = 31 Jan - 1 Mar (30 hari, TIDAK
        // berhenti di akhir Februari).
        $tglMasuk = Carbon::parse('2026-01-31');

        $range = $this->calc->periodRange($tglMasuk, 1);

        $this->assertTrue($range['end']->isSameDay(Carbon::parse('2026-03-01')));
    }

    public function test_day_29_still_period_1_day_30_becomes_period_2_not_prorated(): void
    {
        $tglMasuk = Carbon::parse('2026-05-05');

        // Hari ke-29 (3 Juni) -- masih periode 1.
        $this->assertSame(1, $this->calc->periodNumberFor($tglMasuk, Carbon::parse('2026-06-03')));

        // Hari ke-30 (4 Juni) -- LANGSUNG periode 2 penuh, bukan periode
        // 1.97 atau semacamnya -- ini yang dimaksud "tidak diprorata".
        $this->assertSame(2, $this->calc->periodNumberFor($tglMasuk, Carbon::parse('2026-06-04')));
    }

    public function test_period_number_on_entry_date_itself_is_period_1(): void
    {
        $tglMasuk = Carbon::parse('2026-05-05');

        $this->assertSame(1, $this->calc->periodNumberFor($tglMasuk, $tglMasuk));
    }

    public function test_periods_due_is_never_less_than_one_even_same_day(): void
    {
        $tglMasuk = Carbon::parse('2026-05-05');

        // prd.md §5.6: "minimum 1 periode".
        $this->assertSame(1, $this->calc->periodsDueAsOf($tglMasuk, $tglMasuk));
    }

    public function test_periods_due_reflects_multiple_elapsed_periods(): void
    {
        $tglMasuk = Carbon::parse('2026-05-05');

        // 65 hari setelah masuk = day 65 -> intdiv(65,30)=2 -> periode 3.
        $this->assertSame(3, $this->calc->periodsDueAsOf($tglMasuk, $tglMasuk->copy()->addDays(65)));
    }

    public function test_cage_leaving_mid_period_does_not_reduce_period_count_no_refund(): void
    {
        // prd.md §5.6: cage keluar di tengah periode tetap ditagih 1 periode
        // penuh, tidak ada refund. periodsDueAsOf tidak punya konsep
        // "keluar" sama sekali -- ia cuma tahu "sudah sampai periode
        // berapa", yang MEMANG artinya periode itu utuh tertagih tanpa
        // peduli cage sudah keluar di tengah jalan atau belum. Dites di
        // sini supaya eksplisit, bukan cuma tersirat dari nama method.
        $tglMasuk = Carbon::parse('2026-05-05');
        $tglKeluarDiTengahPeriode2 = Carbon::parse('2026-06-10'); // hari ke-36, tengah periode 2

        $this->assertSame(2, $this->calc->periodsDueAsOf($tglMasuk, $tglKeluarDiTengahPeriode2));
    }

    public function test_days_stored_matches_literal_formula_same_day_is_zero(): void
    {
        $tglMasuk = Carbon::parse('2026-05-05');

        // AGENTS-developer-B.md §4 poin 16: selisih polos, bukan +1.
        $this->assertSame(0, $this->calc->daysStored($tglMasuk, $tglMasuk));
        $this->assertSame(5, $this->calc->daysStored($tglMasuk, $tglMasuk->copy()->addDays(5)));
    }

    public function test_period_range_rejects_period_less_than_one(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        $this->calc->periodRange(Carbon::parse('2026-05-05'), 0);
    }
}
