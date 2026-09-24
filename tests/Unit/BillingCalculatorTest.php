<?php

namespace Tests\Unit;

use App\Services\Billing\BillingCalculator;
use App\Services\Billing\BillingLine;
use App\Services\Billing\BillingRate;
use App\Services\Billing\CageBillingInput;
use App\Services\Billing\ExitEvent;
use App\Services\BillingPeriodCalculator;
use Illuminate\Support\Carbon;
use PHPUnit\Framework\TestCase;

/**
 * Billing C3: BillingCalculator murni + fixture emas spek 9.3a (KG Daily
 * Rp 20/kg/hari, minimum 10 hari, September 2026). Tanpa DB.
 */
class BillingCalculatorTest extends TestCase
{
    private BillingCalculator $calc;

    protected function setUp(): void
    {
        parent::setUp();

        $this->calc = new BillingCalculator(new BillingPeriodCalculator);
    }

    private function d(string $tanggal): Carbon
    {
        return Carbon::parse($tanggal)->startOfDay();
    }

    private function daily(float $tarif = 20, ?int $minHari = null, float $minNominal = 0): BillingRate
    {
        return new BillingRate(BillingRate::BASIS_DAY, $tarif, $minNominal, $minHari, 'net_kg', 1, 'Storage - KG Daily');
    }

    private function monthlyRate(float $tarif, string $qty = 'flat', float $minNominal = 0): BillingRate
    {
        return new BillingRate(BillingRate::BASIS_MONTH, $tarif, $minNominal, null, $qty, 2, 'Storage - Pallet');
    }

    /** @return array<int, BillingLine> */
    private function hitung(CageBillingInput $cage, BillingRate $rate, string $bulan = '2026-09-15'): array
    {
        return $this->calc->calculate($cage, $rate, $this->d($bulan));
    }

    private function total(array $lines): float
    {
        return round(array_sum(array_map(fn (BillingLine $l) => $l->jumlah, $lines)), 2);
    }

    // ---------------- fixture emas spek 9.3a ----------------

    public function test_golden_fixture_five_pallets_total_1088000(): void
    {
        $cages = [
            // palet 004: 800 kg tersimpan penuh sepanjang September (masuk Agustus)
            new CageBillingInput(4, '004', $this->d('2026-08-10'), 800),
            // palet 002: 700 kg keluar 2 Sep
            new CageBillingInput(2, '002', $this->d('2026-08-10'), 700, [new ExitEvent($this->d('2026-09-02'), 700)]),
            new CageBillingInput(9, '009', $this->d('2026-08-10'), 800, [new ExitEvent($this->d('2026-09-04'), 800)]),
            new CageBillingInput(17, '017', $this->d('2026-08-10'), 700, [new ExitEvent($this->d('2026-09-08'), 700)]),
            new CageBillingInput(1, '001', $this->d('2026-08-10'), 700, [new ExitEvent($this->d('2026-09-12'), 700)]),
        ];

        $hasil = array_map(fn ($c) => $this->total($this->hitung($c, $this->daily())), $cages);

        $this->assertSame([480000.0, 140000.0, 160000.0, 140000.0, 168000.0], $hasil);
        $this->assertSame(1088000.0, array_sum($hasil));
    }

    public function test_palet_004_is_30_days_no_minimum_needed(): void
    {
        $lines = $this->hitung(new CageBillingInput(4, '004', $this->d('2026-08-10'), 800), $this->daily());

        $this->assertCount(1, $lines);
        $this->assertSame(BillingLine::SEWA_HARIAN_SISA, $lines[0]->jenisBaris);
        $this->assertSame(30, $lines[0]->hari);
        $this->assertSame(800.0, $lines[0]->kg);
    }

    public function test_palet_002_exit_2_sep_is_2_days_floored_to_10(): void
    {
        $lines = $this->hitung(new CageBillingInput(2, '002', $this->d('2026-08-10'), 700, [new ExitEvent($this->d('2026-09-02'), 700)]), $this->daily());

        $this->assertCount(1, $lines, 'keluar seluruhnya dalam bulan itu: tanpa baris sisa');
        $this->assertSame(10, $lines[0]->hari);
        $this->assertSame(140000.0, $lines[0]->jumlah);
    }

    public function test_palet_001_exit_12_sep_is_12_days_above_minimum(): void
    {
        $lines = $this->hitung(new CageBillingInput(1, '001', $this->d('2026-08-10'), 700, [new ExitEvent($this->d('2026-09-12'), 700)]), $this->daily());

        $this->assertSame(12, $lines[0]->hari);
        $this->assertSame(168000.0, $lines[0]->jumlah);
    }

    public function test_palet_016_two_partial_exits_make_two_separate_lines(): void
    {
        $cage = new CageBillingInput(16, '016', $this->d('2026-08-10'), 600, [
            new ExitEvent($this->d('2026-09-02'), 200, 11),
            new ExitEvent($this->d('2026-09-08'), 400, 12),
        ]);

        $lines = $this->hitung($cage, $this->daily());

        $this->assertCount(2, $lines);
        $this->assertSame([40000.0, 80000.0], [$lines[0]->jumlah, $lines[1]->jumlah]);
        $this->assertSame([11, 12], [$lines[0]->movementId, $lines[1]->movementId]);
    }

    public function test_rolling_month_masuk_10_mei_keluar_15_juni_is_one_month_plus_6_days(): void
    {
        $cage = new CageBillingInput(1, 'X', $this->d('2026-05-10'), 100, [], $this->d('2026-06-15'));

        $lines = $this->hitung($cage, $this->monthlyRate(150000), '2026-06-15');

        $this->assertSame([BillingLine::SEWA_BULAN_PENUH, BillingLine::SEWA_SISA_HARI], [$lines[0]->jenisBaris, $lines[1]->jenisBaris]);
        $this->assertSame('2026-05-10', $lines[0]->periodeAwal->toDateString());
        $this->assertSame('2026-06-09', $lines[0]->periodeAkhir->toDateString());
        $this->assertSame(6, $lines[1]->hari);
        $this->assertSame(150000.0, $lines[0]->jumlah);
        $this->assertSame(30000.0, $lines[1]->jumlah, '6 hari x 150000/30');
    }

    // ---------------- batas bulan ----------------

    public function test_month_length_28_29_30_31(): void
    {
        $cage = new CageBillingInput(1, 'X', $this->d('2025-01-01'), 10);

        foreach (['2026-02-10' => 28, '2028-02-10' => 29, '2026-04-10' => 30, '2026-08-10' => 31] as $bulan => $hari) {
            $line = $this->hitung($cage, $this->daily(1), $bulan)[0];
            $this->assertSame($hari, $line->hari, $bulan);
        }
    }

    public function test_cage_entering_mid_month_counts_from_entry_date_inclusive(): void
    {
        // masuk 17 Sep -> 17..30 = 14 hari
        $line = $this->hitung(new CageBillingInput(1, 'X', $this->d('2026-09-17'), 100), $this->daily())[0];

        $this->assertSame(14, $line->hari);
        $this->assertSame(100 * 14 * 20.0, $line->jumlah);
    }

    public function test_sisa_line_has_no_minimum_days_only_exit_lines_do(): void
    {
        // masuk 28 Sep, masih tersimpan: 3 hari (28,29,30) -- TIDAK di-floor ke 10 (R5)
        $line = $this->hitung(new CageBillingInput(1, 'X', $this->d('2026-09-28'), 100), $this->daily())[0];

        $this->assertSame(3, $line->hari);
        $this->assertSame(6000.0, $line->jumlah);
    }

    public function test_exit_on_first_day_of_month_is_1_day_floored_to_10(): void
    {
        $line = $this->hitung(new CageBillingInput(1, 'X', $this->d('2026-08-01'), 50, [new ExitEvent($this->d('2026-09-01'), 50)]), $this->daily())[0];

        $this->assertSame(10, $line->hari);
    }

    public function test_exit_on_entry_day_is_1_day_floored_to_10(): void
    {
        $line = $this->hitung(new CageBillingInput(1, 'X', $this->d('2026-09-10'), 50, [new ExitEvent($this->d('2026-09-10'), 50)]), $this->daily())[0];

        $this->assertSame(10, $line->hari);
    }

    public function test_previous_month_exit_reduces_remaining_kg_but_is_not_billed_this_month(): void
    {
        $cage = new CageBillingInput(1, 'X', $this->d('2026-07-01'), 500, [new ExitEvent($this->d('2026-08-15'), 200)]);

        $lines = $this->hitung($cage, $this->daily());

        $this->assertCount(1, $lines);
        $this->assertSame(300.0, $lines[0]->kg, 'sisa = 500 - 200 (keluar Agustus)');
    }

    public function test_exit_next_month_does_not_affect_this_month(): void
    {
        $cage = new CageBillingInput(1, 'X', $this->d('2026-08-10'), 500, [new ExitEvent($this->d('2026-10-05'), 500)]);

        $lines = $this->hitung($cage, $this->daily());

        $this->assertCount(1, $lines);
        $this->assertSame(500.0, $lines[0]->kg);
        $this->assertSame(30, $lines[0]->hari);
    }

    public function test_zero_remaining_kg_produces_no_sisa_line(): void
    {
        $lines = $this->hitung(new CageBillingInput(1, 'X', $this->d('2026-08-10'), 0), $this->daily());

        $this->assertSame([], $lines);
    }

    public function test_cage_not_yet_entered_produces_nothing(): void
    {
        $this->assertSame([], $this->hitung(new CageBillingInput(1, 'X', $this->d('2026-10-01'), 100), $this->daily()));
    }

    public function test_partial_exit_then_remaining_stored_gives_exit_line_and_sisa_line(): void
    {
        $cage = new CageBillingInput(1, 'X', $this->d('2026-08-10'), 600, [new ExitEvent($this->d('2026-09-20'), 200)]);

        $lines = $this->hitung($cage, $this->daily());

        $this->assertSame([BillingLine::SEWA_HARIAN, BillingLine::SEWA_HARIAN_SISA], [$lines[0]->jenisBaris, $lines[1]->jenisBaris]);
        $this->assertSame(20 * 200 * 20.0, $lines[0]->jumlah);
        $this->assertSame(400.0, $lines[1]->kg);
        $this->assertSame(30, $lines[1]->hari);
    }

    public function test_custom_minimum_hari_from_pricing_type_is_used(): void
    {
        $line = $this->hitung(new CageBillingInput(1, 'X', $this->d('2026-08-10'), 100, [new ExitEvent($this->d('2026-09-02'), 100)]), $this->daily(20, 5))[0];

        $this->assertSame(5, $line->hari);
    }

    public function test_nominal_minimum_applies_per_exit_line_but_not_to_sisa_line(): void
    {
        $cage = new CageBillingInput(1, 'X', $this->d('2026-08-10'), 110, [new ExitEvent($this->d('2026-09-02'), 10)]);

        $lines = $this->hitung($cage, $this->daily(1, null, 5000));

        $this->assertSame(5000.0, $lines[0]->jumlah, '10 kg x 10 hari x 1 = 100 -> dinaikkan ke minimum nominal 5000');
        $this->assertSame(100 * 30 * 1.0, $lines[1]->jumlah, 'sisa tanpa minimum nominal');
    }

    // ---------------- basis bulanan ----------------

    public function test_monthly_per_pallet_flat_and_cursor_are_respected(): void
    {
        $cage = new CageBillingInput(1, 'X', $this->d('2026-05-05'), 100, [], null, $this->d('2026-06-04'));

        $lines = $this->hitung($cage, $this->monthlyRate(150000), '2026-06-15');

        $this->assertCount(1, $lines, 'bulan 1 (5 Mei-4 Jun) sudah ditagih via kursor; hanya sisa 5-30 Jun');
        $this->assertSame(BillingLine::SEWA_SISA_HARI, $lines[0]->jenisBaris);
        $this->assertSame(26, $lines[0]->hari);
        $this->assertSame('2026-06-30', $lines[0]->newCursor->toDateString());
    }

    public function test_monthly_per_kg_uses_kg_at_end_of_billed_range_from_history_not_current(): void
    {
        // 600 kg, 200 kg keluar 20 Mei: bulan penuh 10 Mei-9 Jun ditagih dgn kg akhir rentang (400).
        $cage = new CageBillingInput(1, 'X', $this->d('2026-05-10'), 600, [new ExitEvent($this->d('2026-05-20'), 200)]);

        $lines = $this->hitung($cage, $this->monthlyRate(100, 'net_kg'), '2026-06-30');

        $this->assertSame(400.0, $lines[0]->kg);
        $this->assertSame(40000.0, $lines[0]->jumlah);
    }

    public function test_monthly_nominal_minimum_applies_to_full_month_line_only(): void
    {
        $cage = new CageBillingInput(1, 'X', $this->d('2026-05-10'), 1, [], $this->d('2026-06-15'));

        $lines = $this->hitung($cage, $this->monthlyRate(10, 'net_kg', 100000), '2026-06-15');

        $this->assertSame(100000.0, $lines[0]->jumlah);
        $this->assertLessThan(100.0, $lines[1]->jumlah);
    }

    public function test_monthly_stops_at_tgl_keluar(): void
    {
        $cage = new CageBillingInput(1, 'X', $this->d('2026-05-05'), 100, [], $this->d('2026-05-20'));

        $lines = $this->hitung($cage, $this->monthlyRate(150000), '2026-08-31');

        $this->assertCount(1, $lines);
        $this->assertSame(16, $lines[0]->hari);
    }

    public function test_transaction_basis_is_not_supported_yet(): void
    {
        $this->expectException(\LogicException::class);

        $this->hitung(new CageBillingInput(1, 'X', $this->d('2026-08-10'), 1), new BillingRate(BillingRate::BASIS_TRANSACTION, 1));
    }

    public function test_calculator_is_pure_same_input_same_output(): void
    {
        $cage = new CageBillingInput(1, 'X', $this->d('2026-08-10'), 600, [new ExitEvent($this->d('2026-09-20'), 200)]);

        $a = $this->hitung($cage, $this->daily());
        $b = $this->hitung($cage, $this->daily());

        $this->assertEquals($a, $b);
    }
}
