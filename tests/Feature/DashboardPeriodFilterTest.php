<?php

namespace Tests\Feature;

use App\CageStatus;
use App\DashboardPeriod;
use App\Filament\Pages\LaporanGrafik;
use App\Filament\Widgets\CageStatusChartWidget;
use App\Filament\Widgets\GoodsFlowChartWidget;
use App\Filament\Widgets\OperationalOverviewWidget;
use App\Models\Cage;
use App\Models\Customer;
use App\Models\InboundOrder;
use App\Models\OutboundLine;
use App\Models\OutboundOrder;
use App\Models\PalletType;
use App\Models\Pick;
use App\Models\Product;
use App\Models\StockMovement;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * User minta Home tidak lagi terkunci ke "hari ini" (2026-09-04):
 * "jangan today aja, bisa di set hari ini 7 hari 1 bulan 1 tahun gitu
 * gitu". Test ini mengunci hal-hal yang gampang diam-diam melenceng:
 * batas rentang tiap periode, rentang PEMBANDING (dipakai teks "+3 dari
 * 7 hari sebelumnya"), jumlah bucket chart, dan bahwa widget benar-benar
 * ikut berubah waktu filter diganti -- bukan cuma labelnya.
 *
 * Data dibuat lewat `Model::create()` (bukan factory) mengikuti pola
 * yang sudah dipakai test lain di proyek ini -- cuma UserFactory yang
 * ada di database/factories/.
 */
class DashboardPeriodFilterTest extends TestCase
{
    use RefreshDatabase;

    protected Customer $customer;

    protected Product $product;

    protected function setUp(): void
    {
        parent::setUp();

        // Semua skenario di sini dipatok ke satu tanggal supaya batas
        // rentang bisa di-assert dengan angka pasti, bukan relatif.
        $this->travelTo('2026-09-04 10:00:00');

        $this->actingAs(User::factory()->admin()->create());

        $this->customer = Customer::create(['kode' => 'CUST1', 'nama' => 'PT Uji']);
        $this->product = Product::create([
            'customer_id' => $this->customer->id,
            'kode' => 'SKU1',
            'deskripsi' => 'Produk Uji',
            'uom' => 'dus',
        ]);
    }

    protected function makeInbound(string $tanggal): InboundOrder
    {
        return InboundOrder::create(['customer_id' => $this->customer->id, 'tanggal' => $tanggal]);
    }

    protected function makeCage(array $overrides = []): Cage
    {
        $pallet = PalletType::create(['nama' => 'Palet '.rand(100000, 999999), 'tare_kg' => 20]);

        return Cage::create(array_merge([
            'cage_id' => 'CG-'.rand(1000000, 9999999),
            'barcode' => 'CG-'.rand(1000000, 9999999),
            'inbound_id' => $this->makeInbound('2026-09-01')->id,
            'product_id' => $this->product->id,
            'customer_id' => $this->customer->id,
            'jumlah_dus_awal' => 10,
            'jumlah_dus_sisa' => 10,
            'pallet_type_id' => $pallet->id,
            'gross_kg' => 120,
            'tare_kg' => 20,
            'net_kg' => 100,
            'lot_no' => 'LOT1',
            'status' => CageStatus::STORED,
            'stock_status' => 'Normal',
            'tgl_masuk' => '2026-09-01',
        ], $overrides));
    }

    /** @return array<string, mixed> */
    protected function statsFor(string $period): array
    {
        return Livewire::test(OperationalOverviewWidget::class, ['filters' => ['period' => $period]])
            ->instance()
            ->computeStats();
    }

    /** @return array{labels: array<int, string>, masuk: array<int, float>, keluar: array<int, float>} */
    protected function seriesFor(string $period): array
    {
        return Livewire::test(GoodsFlowChartWidget::class, ['filters' => ['period' => $period]])
            ->instance()
            ->computeSeries();
    }

    public function test_report_charts_start_with_seven_days_even_after_a_previous_session_selection(): void
    {
        $sessionKey = (new LaporanGrafik)->getFiltersSessionKey();
        session()->put($sessionKey, ['period' => '30d']);

        Livewire::test(LaporanGrafik::class)
            ->assertSet('filters.period', '7d')
            ->set('filters.period', '1y')
            ->assertSet('filters.period', '1y');

        Livewire::test(LaporanGrafik::class)->assertSet('filters.period', '7d');
    }

    public function test_period_ranges_and_buckets_are_what_the_labels_promise(): void
    {
        $today = DashboardPeriod::TODAY;
        $this->assertSame('2026-09-04', $today->start()->toDateString());
        $this->assertSame('2026-09-04 23:59:59', $today->end()->toDateTimeString());
        $this->assertSame('2026-09-03', $today->previousStart()->toDateString());
        $this->assertSame('2026-09-03', $today->previousEnd()->toDateString());
        $this->assertCount(1, $today->buckets());

        $week = DashboardPeriod::WEEK;
        $this->assertSame('2026-08-29', $week->start()->toDateString(), '7 hari harus INKLUSIF hari ini (29 Agu s/d 4 Sep = 7 hari).');
        $this->assertSame('2026-08-22', $week->previousStart()->toDateString());
        $this->assertSame('2026-08-28', $week->previousEnd()->toDateString(), 'Rentang pembanding tidak boleh tumpang tindih dengan rentang utama.');
        $this->assertCount(7, $week->buckets());

        $month = DashboardPeriod::MONTH;
        $this->assertSame('2026-08-06', $month->start()->toDateString());
        $this->assertSame('2026-08-05', $month->previousEnd()->toDateString());
        $this->assertCount(30, $month->buckets());

        // 1 tahun = 12 bulan kalender penuh mundur ke AWAL bulan, bukan
        // 365 hari mundur -- supaya chart-nya pas 12 batang bulanan.
        $year = DashboardPeriod::YEAR;
        $this->assertSame('2025-10-01', $year->start()->toDateString());
        $this->assertSame('2024-10-01', $year->previousStart()->toDateString());
        $this->assertSame('2025-09-30', $year->previousEnd()->toDateString());
        $this->assertCount(12, $year->buckets());
        $this->assertSame('month', $year->bucketUnit());
    }

    public function test_unknown_or_missing_filter_value_falls_back_to_default_instead_of_throwing(): void
    {
        // State filter datang dari form Livewire -- null saat render
        // pertama, dan bisa jadi apa pun kalau payload-nya diutak-atik.
        // `from()` mentah akan melempar ValueError di situ.
        $this->assertSame(DashboardPeriod::WEEK, DashboardPeriod::fromFilter(null));
        $this->assertSame(DashboardPeriod::WEEK, DashboardPeriod::fromFilter('bukan-periode'));
        $this->assertSame(DashboardPeriod::WEEK, DashboardPeriod::fromFilter(123));
        $this->assertSame(DashboardPeriod::TODAY, DashboardPeriod::fromFilter('today'));
        $this->assertSame(DashboardPeriod::YEAR, DashboardPeriod::fromFilter('1y'));
    }

    public function test_stats_widget_counts_only_what_falls_inside_the_selected_period(): void
    {
        $this->makeInbound('2026-09-04');
        $this->makeInbound('2026-09-01');
        $this->makeInbound('2026-05-27');

        $this->assertSame(1, $this->statsFor('today')['inbound']['current'], 'Hari Ini harus cuma order tanggal 4 Sep.');
        $this->assertSame(2, $this->statsFor('7d')['inbound']['current'], '7 Hari harus mencakup 1 Sep & 4 Sep, tapi bukan 27 Mei.');
        $this->assertSame(2, $this->statsFor('30d')['inbound']['current']);
        $this->assertSame(3, $this->statsFor('1y')['inbound']['current'], '1 Tahun harus mencakup ketiganya.');
    }

    public function test_stats_widget_compares_against_the_previous_equivalent_period_not_yesterday(): void
    {
        // Periode berjalan (29 Agu - 4 Sep): 3 order.
        foreach (['2026-08-29', '2026-09-02', '2026-09-04'] as $tanggal) {
            $this->makeInbound($tanggal);
        }

        // Periode pembanding (22 - 28 Agu): 1 order.
        $this->makeInbound('2026-08-25');

        // Di luar kedua rentang -- tidak boleh terhitung di mana pun.
        $this->makeInbound('2026-08-01');

        $stats = $this->statsFor('7d');
        $this->assertSame(3, $stats['inbound']['current']);
        $this->assertSame(1, $stats['inbound']['previous']);

        $html = Livewire::test(OperationalOverviewWidget::class, ['filters' => ['period' => '7d']])->html();
        $this->assertStringContainsString('Inbound 7 Hari', $html, 'Judul kartu harus ikut periode terpilih.');
        $this->assertMatchesRegularExpression('/fi-wi-stats-overview-stat-description[^>]*>\s*\+2\s*</', $html);
        $this->assertStringNotContainsString('dari 7 hari sebelumnya', $html);
        $this->assertStringNotContainsString('dari kemarin', $html, 'Pembanding lama "vs kemarin" tidak boleh muncul lagi di periode 7 hari.');
    }

    public function test_goods_flow_chart_has_one_bucket_per_period_unit_and_sums_weight_into_the_right_bucket(): void
    {
        $this->makeCage(['tgl_masuk' => '2026-09-02', 'net_kg' => 120.50]);
        $this->makeCage(['tgl_masuk' => '2026-09-04', 'net_kg' => 80.00]);

        $series = $this->seriesFor('7d');

        $this->assertCount(7, $series['labels']);
        $this->assertCount(7, $series['masuk']);
        $this->assertCount(7, $series['keluar']);

        // Bucket 29 Agu..4 Sep -> indeks 4 = 2 Sep, indeks 6 = 4 Sep.
        $this->assertSame(120.50, $series['masuk'][4]);
        $this->assertSame(80.00, $series['masuk'][6]);
        $this->assertSame(0.0, $series['masuk'][0], 'Tanggal tanpa data harus 0, bukan hilang dari deret.');
        $this->assertSame(200.50, array_sum($series['masuk']));

        // Periode 1 tahun mengelompokkan per BULAN -- kedua cage jatuh di
        // bucket yang sama (Sep 2026), jadi 12 bucket & totalnya menyatu.
        $yearly = $this->seriesFor('1y');
        $this->assertCount(12, $yearly['masuk']);
        $this->assertSame(200.50, $yearly['masuk'][11], 'Bucket bulan terakhir harus menampung kedua cage September.');
    }

    public function test_goods_flow_chart_counts_outbound_weight_from_picks(): void
    {
        $cage = $this->makeCage(['status' => CageStatus::PICKED]);
        $order = OutboundOrder::create(['customer_id' => $this->customer->id, 'tanggal' => '2026-09-03']);
        $line = OutboundLine::create([
            'outbound_id' => $order->id,
            'product_id' => $this->product->id,
            'qty_diminta' => 10,
            'uom' => 'dus',
        ]);

        Pick::create([
            'outbound_id' => $order->id,
            'outbound_line_id' => $line->id,
            'cage_id' => $cage->id,
            'dus_rencana' => 5,
            'net_kg_keluar' => 75.25,
            'picked_at' => '2026-09-03 14:30:00', 'gateout_at' => '2026-09-03 14:30:00',
        ]);

        $series = $this->seriesFor('7d');

        // Indeks 5 = 3 Sep. Jam 14:30 harus tetap terhitung -- batas atas
        // rentang pakai endOfDay(), bukan midnight.
        $this->assertSame(75.25, $series['keluar'][5]);
        $this->assertSame(75.25, array_sum($series['keluar']));
    }

    public function test_received_weight_chart_stays_historical_after_partial_pick(): void
    {
        $cage = $this->makeCage(['tgl_masuk' => '2026-09-02', 'net_kg' => 30, 'status' => CageStatus::PARTIAL]);
        StockMovement::create(['cage_id' => $cage->id, 'tipe' => 'IN', 'dus' => 25, 'net_kg' => 250, 'tanggal' => '2026-09-02']);
        StockMovement::create(['cage_id' => $cage->id, 'tipe' => 'OUT', 'dus' => 22, 'net_kg' => 220, 'tanggal' => '2026-09-04']);

        $series = $this->seriesFor('7d');
        $this->assertSame(250.0, $series['masuk'][4]);
        $this->assertSame(250.0, $this->statsFor('7d')['berat_masuk']['current']);
        $this->assertSame(30.0, (float) $cage->fresh()->net_kg);
    }

    public function test_compact_kpi_cards_omit_sparklines_for_every_period(): void
    {
        // `getCachedStats()` protected di StatsOverviewWidget -- dipanggil
        // lewat closure yang di-bind ke instance-nya (bukan mengendurkan
        // visibility di kode produksi cuma demi test).
        $charts = fn (string $period) => collect(
            (fn () => $this->getCachedStats())->call(
                Livewire::test(OperationalOverviewWidget::class, ['filters' => ['period' => $period]])->instance()
            )
        )->map(fn ($stat) => $stat->getChart())->filter();

        foreach (DashboardPeriod::cases() as $period) {
            $this->assertCount(0, $charts($period->value), 'Kartu ringkas tidak memakai sparkline; grafik utama tersedia di bawahnya.');
        }
    }

    public function test_cage_status_doughnut_covers_every_in_warehouse_status_and_excludes_out(): void
    {
        $this->makeCage(['status' => CageStatus::PENDING]);
        $this->makeCage(['status' => CageStatus::PENDING]);
        $this->makeCage(['status' => CageStatus::STORED]);
        $this->makeCage(['status' => CageStatus::PARTIAL]);
        $this->makeCage(['status' => CageStatus::PICKED]);
        $this->makeCage(['status' => CageStatus::OUT]);

        $counts = Livewire::test(CageStatusChartWidget::class)->instance()->computeCounts();

        $this->assertSame(
            ['PENDING' => 2, 'STORED' => 1, 'PARTIAL' => 1, 'PICKED' => 1],
            $counts,
            'Cage OUT sudah keluar gudang -- tidak boleh ikut, dan status bernilai 0 tetap harus muncul sebagai kunci.'
        );
    }

    public function test_dashboard_renders_the_period_toggle_with_every_option(): void
    {
        $html = Livewire::test(LaporanGrafik::class)->assertOk()->html();

        foreach (DashboardPeriod::options() as $label) {
            $this->assertStringContainsString($label, $html, "Opsi periode '{$label}' harus tampil di filter Home.");
        }
    }

    public function test_switching_the_period_flows_through_to_the_widgets(): void
    {
        $this->makeInbound('2026-09-04');
        $this->makeInbound('2026-08-20');

        $dashboard = Livewire::test(LaporanGrafik::class);

        // Default 7 hari -> cuma order 4 Sep yang masuk.
        $this->assertSame('7d', $dashboard->get('filters.period'));
        $this->assertSame(1, $this->statsFor('7d')['inbound']['current']);

        $dashboard->set('filters.period', '30d')->assertOk();
        $this->assertSame('30d', $dashboard->get('filters.period'));

        // Widget membaca state yang sama lewat prop `filters` -- 30 hari
        // mencakup 20 Agu juga.
        $this->assertSame(2, $this->statsFor('30d')['inbound']['current']);
    }

    public function test_subheading_stays_concise_when_the_selected_period_changes(): void
    {
        $dashboard = Livewire::test(LaporanGrafik::class);
        foreach (['7d', '1y', 'today', '30d'] as $period) {
            $dashboard->set('filters.period', $period);
            $this->assertSame('Ringkasan operasional cold storage.', $dashboard->instance()->getSubheading());
        }
    }
}
