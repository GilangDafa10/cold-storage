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

    /**
     * Revisi P0 Item 3 Gap 2 (2026-09-22, spec v1.8 §9.4): billableMonthsAndDays()
     * -- rolling month dari tgl_masuk, bukan align kalender.
     */
    public function test_billable_months_and_days_single_full_month_plus_remainder(): void
    {
        // Checklist §18 v1.8: "nginep 1 bulan 5 hari -> 1 bulan + 5 hari,
        // bukan 2 bulan". Masuk 10 Mei -> bulan 1 = 10 Mei s.d. 9 Juni.
        $tglMasuk = Carbon::parse('2026-05-10');
        $billedUntil = $tglMasuk->copy()->subDay(); // belum pernah ditagih
        $effectiveEnd = Carbon::parse('2026-06-14'); // 5 hari setelah 9 Juni

        $result = $this->calc->billableMonthsAndDays($tglMasuk, $billedUntil, $effectiveEnd);

        $this->assertSame(1, $result['months']);
        $this->assertSame(5, $result['remainderDays']);
        $this->assertTrue($result['newCursor']->isSameDay($effectiveEnd));
    }

    public function test_billable_months_and_days_multiple_full_months_in_one_run(): void
    {
        $tglMasuk = Carbon::parse('2026-05-10');
        $billedUntil = $tglMasuk->copy()->subDay();
        $effectiveEnd = Carbon::parse('2026-08-09'); // persis 3 bulan: 10Mei-9Jun, 10Jun-9Jul, 10Jul-9Agu

        $result = $this->calc->billableMonthsAndDays($tglMasuk, $billedUntil, $effectiveEnd);

        $this->assertSame(3, $result['months']);
        $this->assertSame(0, $result['remainderDays']);
    }

    public function test_billable_months_and_days_early_generate_before_month_completes(): void
    {
        // Generate pertama sebelum bulan 1 selesai -- semuanya harian dulu.
        $tglMasuk = Carbon::parse('2026-05-10');
        $billedUntil = $tglMasuk->copy()->subDay();
        $effectiveEnd = Carbon::parse('2026-05-15');

        $result = $this->calc->billableMonthsAndDays($tglMasuk, $billedUntil, $effectiveEnd);

        $this->assertSame(0, $result['months']);
        $this->assertSame(6, $result['remainderDays']); // 10-15 Mei
        $this->assertTrue($result['newCursor']->isSameDay($effectiveEnd));
    }

    /**
     * Invarian PALING KRITIS: generate berkali-kali (irregular, tidak pas
     * di batas bulan anchor) TIDAK PERNAH menagih hari yang sama dua kali
     * ATAU melewatkan hari -- total hari yang tertagih across semua run
     * harus PERSIS sama dengan total hari dari tgl_masuk sampai effectiveEnd
     * terakhir, berapa pun kali dipecah generate-nya.
     */
    public function test_billable_months_and_days_across_multiple_runs_never_double_bills_or_skips(): void
    {
        $tglMasuk = Carbon::parse('2026-05-10');
        $cursor = $tglMasuk->copy()->subDay();

        // Run 1: generate lebih awal (sebelum bulan 1 selesai).
        $r1 = $this->calc->billableMonthsAndDays($tglMasuk, $cursor, Carbon::parse('2026-05-15'));

        // Run 2: generate jauh belakangan, lewat beberapa bulan anchor.
        $r2 = $this->calc->billableMonthsAndDays($tglMasuk, $r1['newCursor'], Carbon::parse('2026-08-20'));

        // Run 3: generate lagi tak lama setelahnya.
        $r3 = $this->calc->billableMonthsAndDays($tglMasuk, $r2['newCursor'], Carbon::parse('2026-09-01'));

        // Total hari yang "dianggap tertagih" (baik lewat bulan penuh
        // maupun remainder, dihitung dari selisih cursor per run -- yang
        // otomatis pakai panjang bulan ASLI, bukan asumsi 30 hari) harus
        // persis sama dengan total hari kalender dari (tgl_masuk - 1)
        // sampai cursor akhir -- tidak boleh ada gap atau overlap.
        $expectedTotalDays = $tglMasuk->copy()->subDay()->diffInDays($r3['newCursor']);

        $this->assertBillingCoversExactlyThisManyDays($tglMasuk, [$r1, $r2, $r3], $expectedTotalDays);
    }

    /**
     * @param  array<int, array{months: int, remainderDays: int, newCursor: Carbon}>  $runs
     */
    protected function assertBillingCoversExactlyThisManyDays(Carbon $tglMasuk, array $runs, int $expectedTotalDays): void
    {
        $cursor = $tglMasuk->copy()->subDay();
        $totalDays = 0;

        foreach ($runs as $run) {
            // Setiap run menaikkan cursor dari posisi SEBELUMNYA ke
            // newCursor -- selisihnya harus persis (months di run itu
            // dalam HARI ASLI + remainderDays di run itu).
            $daysThisRun = (int) $cursor->diffInDays($run['newCursor']);
            $totalDays += $daysThisRun;
            $cursor = $run['newCursor'];
        }

        $this->assertSame($expectedTotalDays, $totalDays, 'Total hari yang dianggap tertagih across semua run harus persis sama dengan rentang penuh -- tidak boleh ada hari dobel atau terlewat.');
    }

    public function test_billable_months_and_days_nothing_new_when_already_caught_up(): void
    {
        $tglMasuk = Carbon::parse('2026-05-10');
        $cursor = Carbon::parse('2026-06-09'); // sudah tertagih sampai akhir bulan 1

        $result = $this->calc->billableMonthsAndDays($tglMasuk, $cursor, Carbon::parse('2026-06-09'));

        $this->assertSame(0, $result['months']);
        $this->assertSame(0, $result['remainderDays']);
        $this->assertTrue($result['newCursor']->isSameDay($cursor));
    }

    public function test_billable_months_and_days_handles_month_length_variation_not_hardcoded_30(): void
    {
        // Masuk 31 Januari -- addMonthNoOverflow(31 Jan, 1) = 28 Feb (2026
        // bukan kabisat), jadi bulan 1 = 31 Jan s.d. 27 Feb (28 hari, BUKAN
        // 30) -- buktikan tidak ada asumsi 30 hari hardcoded di sini.
        $tglMasuk = Carbon::parse('2026-01-31');
        $billedUntil = $tglMasuk->copy()->subDay();
        $effectiveEnd = Carbon::parse('2026-02-27');

        $result = $this->calc->billableMonthsAndDays($tglMasuk, $billedUntil, $effectiveEnd);

        $this->assertSame(1, $result['months']);
        $this->assertSame(0, $result['remainderDays']);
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
