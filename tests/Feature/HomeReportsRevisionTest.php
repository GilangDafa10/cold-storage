<?php

namespace Tests\Feature;

use App\DashboardPeriod;
use App\Filament\Pages\Dashboard;
use App\Filament\Pages\LaporanGrafik;
use App\Filament\Pages\LaporanOutbound;
use App\Filament\Pages\LaporanStockByLocation;
use App\Filament\Pages\RoomMap;
use App\Filament\Pages\ScanGateOut;
use App\Filament\Resources\CageResource;
use App\Filament\Widgets\ActivityTimelineWidget;
use App\Filament\Widgets\AttentionWidget;
use App\Filament\Widgets\GoodsFlowChartWidget;
use App\Filament\Widgets\HomeOperationalWidget;
use App\Filament\Widgets\OperationalOverviewWidget;
use App\Filament\Widgets\WarehouseActivityChartWidget;
use App\Models\Cage;
use App\Models\Customer;
use App\Models\Invoice;
use App\Models\InvoiceLine;
use App\Models\Location;
use App\Models\OutboundOrder;
use App\Models\Pick;
use App\Models\Product;
use App\Models\Setting;
use App\Models\User;
use App\Services\HomeSummaryService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\Feature\Support\StockAuditTestCase;

class HomeReportsRevisionTest extends StockAuditTestCase
{
    public function test_map_and_home_share_all_warehouse_occupancy_including_schematic_rooms(): void
    {
        $this->actingAs(User::factory()->create());
        foreach (['1', '7', '8'] as $room) {
            $location = Location::create(['chamber' => $room, 'block' => 'A', 'lane' => 1, 'depth' => 1, 'position_number' => 1, 'kapasitas' => 10]);
            $this->cage(['location_id' => $location->id, 'status' => 'STORED']);
        }
        $blocked = Location::create(['chamber' => '1', 'block' => 'A', 'lane' => 2, 'depth' => 1, 'position_number' => 3, 'status' => 'blocked']);
        $this->cage(['location_id' => $blocked->id, 'status' => 'STORED']);
        $summary = Location::occupancySummary();
        $this->assertSame(3, app(HomeSummaryService::class)->snapshot()['occupancy_occupied_locations']);
        Livewire::test(RoomMap::class)->assertSee('data-occupancy="'.e(json_encode($summary)).'"', false);
    }

    public function test_placement_summary_and_forklift_ignore_stale_return_flags_on_departed_cages(): void
    {
        $pending = $this->cage(['status' => 'PENDING', 'location_id' => null]);
        $returning = $this->cage(['status' => 'PARTIAL', 'return_pending_at' => now(), 'location_id' => null]);
        $this->cage(['status' => 'OUT', 'return_pending_at' => now(), 'jumlah_dus_sisa' => 0, 'net_kg' => 0]);
        $this->cage(['status' => 'STORED', 'return_pending_at' => now()]);
        $this->cage(['status' => 'PARTIAL', 'return_pending_at' => null]);
        $before = $this->stockSnapshot();
        $this->assertSame(2, app(HomeSummaryService::class)->snapshot()['waiting_putaway']);
        $summary = Livewire::test(AttentionWidget::class)->instance()->forkliftAttention;
        $this->assertSame(2, $summary['total']);
        $this->assertEqualsCanonicalizing([$pending->id, $returning->id], $summary['tasks']->pluck('id')->all());
        $this->assertSame($before, $this->stockSnapshot());
    }

    public function test_invoice_reviews_are_paginated_and_home_link_selects_the_exact_case_without_writes(): void
    {
        $reviews = collect(range(1, 7))->map(fn ($day) => $this->reserve($this->cage(), 1, [
            'picked_at' => now()->subDays(10), 'gateout_at' => now()->subDays(9),
            'gateout_recorded_at' => now()->subDays(8 - $day), 'gateout_invoice_review' => true,
        ]));
        $before = $this->stockSnapshot();
        $page = Livewire::test(ScanGateOut::class);
        $this->assertSame(7, $page->instance()->invoiceReviews->total());
        $this->assertSame($reviews->take(5)->pluck('id')->all(), $page->instance()->invoiceReviews->pluck('id')->all());
        $page->call('setPage', 2, 'invoiceReviewsPage');
        $this->assertSame($reviews->slice(5)->pluck('id')->values()->all(), $page->instance()->invoiceReviews->pluck('id')->all());
        $page->call('setPage', 999, 'invoiceReviewsPage');
        $this->assertSame(2, $page->instance()->invoiceReviews->currentPage());
        $selected = $reviews->last();
        $linked = Livewire::withQueryParams(['review' => $selected->id])->test(ScanGateOut::class)
            ->assertSet('reviewPickId', $selected->id)->assertSee('Kasus dipilih')
            ->assertSeeHtml('id="invoice-review-case-'.$selected->id.'"');
        $this->assertSame($selected->id, $linked->instance()->invoiceReviews->first()->id);
        $linked->call('setPage', 2, 'invoiceReviewsPage');
        $this->assertSame($reviews->slice(4, 2)->pluck('id')->values()->all(), $linked->instance()->invoiceReviews->pluck('id')->all());
        $this->assertSame($before, $this->stockSnapshot());
        $linked->set('invoiceReviewNotes.'.$selected->id, 'Sudah diperiksa')->call('acknowledgeReview', $selected->id)->assertForbidden();
        $this->assertNull($selected->fresh()->gateout_invoice_reviewed_at);
    }

    public function test_review_handles_completed_links_and_keeps_last_page_valid_after_acknowledgement(): void
    {
        $this->actingAs(User::factory()->supervisor()->create());
        $reviews = collect(range(1, 6))->map(fn ($i) => $this->reserve($this->cage(), 1, [
            'picked_at' => now()->subDays(4), 'gateout_at' => now()->subDays(3),
            'gateout_recorded_at' => now()->subDays(2)->addMinutes($i), 'gateout_invoice_review' => true,
        ]));
        $selected = $reviews->last();
        $page = Livewire::test(ScanGateOut::class)->call('setPage', 2, 'invoiceReviewsPage')
            ->set('invoiceReviewNotes.'.$selected->id, 'Invoice sudah ditinjau')
            ->call('acknowledgeReview', $selected->id)->assertHasNoErrors();
        $this->assertNotNull($selected->fresh()->gateout_invoice_reviewed_at);
        $this->assertSame(1, $page->instance()->invoiceReviews->currentPage());
        $this->assertSame(5, $page->instance()->invoiceReviews->total());
        Livewire::withQueryParams(['review' => $selected->id])->test(ScanGateOut::class)
            ->assertSet('reviewPickId', null)->assertDontSee('Kasus dipilih')
            ->assertNotified('Kasus sudah ditinjau atau tidak tersedia');
        Livewire::withQueryParams(['review' => 'invalid'])->test(ScanGateOut::class)
            ->assertSet('reviewPickId', null)->assertNotified('Kasus sudah ditinjau atau tidak tersedia');
        $this->actingAs(User::factory()->gateSecurity()->create());
        $gate = Livewire::test(ScanGateOut::class);
        $this->expectException(HttpException::class);
        $gate->instance()->invoiceReviews();
    }

    public function test_daily_sql_summary_preserves_receipt_fallbacks_zero_weights_and_distinct_cages_across_orders(): void
    {
        $fallback = $this->cage(['tgl_masuk' => today(), 'net_kg' => 60.25]);
        $fallback->stockMovements()->create(['tipe' => 'OUT', 'dus' => 1, 'net_kg' => 39.75, 'tanggal' => today()]);
        $receipt = $this->cage(['tgl_masuk' => today(), 'net_kg' => 2]);
        foreach ([10.15, 20.25] as $kg) {
            $receipt->stockMovements()->create(['tipe' => 'IN', 'dus' => 1, 'net_kg' => $kg, 'tanggal' => today()]);
        }
        $zero = $this->cage(['tgl_masuk' => today(), 'net_kg' => 50]);
        $zero->stockMovements()->create(['tipe' => 'IN', 'dus' => 0, 'net_kg' => 0, 'tanggal' => today()]);
        $this->reserve($fallback, 1, ['gateout_at' => today(), 'net_kg_keluar' => 10.10]);
        $second = $this->reserve($fallback, 1, ['gateout_at' => today()->addHours(23)->addMinutes(59), 'net_kg_keluar' => 20.20]);
        $other = Customer::create(['kode' => 'SECOND', 'nama' => 'Pelanggan Lain']);
        $second->outboundOrder->update(['customer_id' => $other->id]);
        $before = $this->stockSnapshot();

        $summary = (new \ReflectionMethod(ActivityTimelineWidget::class, 'dailyMovements'))->invoke(new ActivityTimelineWidget, today());
        $this->assertSame(['cages' => 3, 'orders' => 1, 'kg' => 130.4, 'customers' => [
            ['name' => $this->customer->nama, 'cages' => 3, 'kg' => 130.4],
        ]], $summary['in']);
        $this->assertSame(['cages' => 1, 'orders' => 2, 'kg' => 30.3, 'customers' => [
            ['name' => $other->nama, 'cages' => 1, 'kg' => 20.2],
            ['name' => $this->customer->nama, 'cages' => 1, 'kg' => 10.1],
        ]], $summary['out']);
        $this->assertSame($before, $this->stockSnapshot());
    }

    public function test_home_aggregates_do_not_hydrate_transaction_or_location_models_as_volume_grows(): void
    {
        $cage = $this->cage(['tgl_masuk' => today()]);
        $pick = $this->reserve($cage, 1, ['gateout_at' => now(), 'net_kg_keluar' => 10]);
        $template = $pick->getAttributes();
        unset($template['id']);
        DB::table('picks')->insert(array_fill(0, 200, $template));
        $hydrated = 0;
        foreach ([Cage::class, Pick::class, OutboundOrder::class, Customer::class, Location::class] as $model) {
            Event::listen('eloquent.retrieved: '.$model, function () use (&$hydrated) {
                $hydrated++;
            });
        }
        $queries = 0;
        DB::listen(function () use (&$queries) {
            $queries++;
        });
        $summary = (new \ReflectionMethod(ActivityTimelineWidget::class, 'dailyMovements'))->invoke(new ActivityTimelineWidget, today());
        $occupancy = Location::occupancySummary();
        $this->assertSame(0, $hydrated, 'Ringkasan tidak memuat model transaksi/lokasi satu per satu.');
        $this->assertSame(3, $queries, 'Jumlah query tetap untuk dua arah pergerakan dan okupansi.');
        $this->assertSame(1, $summary['out']['cages']);
        $this->assertSame(1, $summary['out']['orders']);
        $this->assertSame(2010.0, $summary['out']['kg']);
        $this->assertCount(1, $summary['out']['customers']);
        $this->assertSame(1, $occupancy['total']);
        $this->assertSame(1, $occupancy['sebagian']);
    }

    public function test_occupancy_aggregate_preserves_empty_blocked_unlimited_and_over_capacity_cases(): void
    {
        $this->actingAs(User::factory()->supervisor()->create());
        Setting::current()->update(['max_stack_height' => 3]);
        $this->assertSame(['total' => 0, 'kosong' => 0, 'penuh' => 0, 'sebagian' => 0, 'persen' => 0.0, 'unlimited' => 0, 'capacity' => 0], Location::occupancySummary());
        $limited = Location::create(['kode' => 'CAP', 'chamber' => '1', 'location_type' => 'rack', 'kapasitas' => 1]);
        $unlimited = Location::create(['kode' => 'FREE', 'chamber' => '1', 'location_type' => 'rack', 'kapasitas' => null]);
        $empty = Location::create(['kode' => 'EMPTY', 'chamber' => '1', 'kapasitas' => 3]);
        $blocked = Location::create(['kode' => 'BLOCK', 'chamber' => '1', 'kapasitas' => 100, 'status' => 'blocked']);
        $this->cage(['location_id' => $limited->id, 'status' => 'STORED']);
        $this->cage(['location_id' => $limited->id, 'status' => 'PARTIAL']);
        $this->cage(['location_id' => $limited->id, 'status' => 'PICKED']);
        $this->cage(['location_id' => $limited->id, 'status' => 'OUT']);
        $this->cage(['location_id' => $unlimited->id]);
        $this->cage(['location_id' => $blocked->id]);
        // Exclude unused locations created by the cage fixture helper.
        Location::whereNotIn('id', [$limited->id, $unlimited->id, $empty->id, $blocked->id])->update(['status' => 'blocked']);
        $this->assertSame(['total' => 3, 'kosong' => 1, 'penuh' => 1, 'sebagian' => 1, 'persen' => 50.0, 'unlimited' => 1, 'capacity' => 4], Location::occupancySummary());
        Location::whereKey($empty->id)->update(['status' => 'blocked']);
        $this->assertSame(200.0, Location::occupancySummary()['persen']);
    }

    public function test_daily_movement_uses_receipt_weight_and_actual_departure_without_double_counting_cages(): void
    {
        $received = $this->cage(['tgl_masuk' => today(), 'net_kg' => 20]);
        $received->stockMovements()->create(['tipe' => 'IN', 'dus' => 10, 'net_kg' => 100, 'tanggal' => today()]);
        $this->cage(['tgl_masuk' => today(), 'net_kg' => 50]);
        $this->cage(['tgl_masuk' => today()->subDay(), 'net_kg' => 500]);
        $first = $this->reserve($received, 3, ['picked_at' => now()->subDays(2), 'gateout_at' => today(), 'dus_aktual' => 3, 'net_kg_keluar' => 30]);
        $this->reserve($received, 2, ['outbound_id' => $first->outbound_id, 'outbound_line_id' => $first->outbound_line_id, 'picked_at' => now(), 'gateout_at' => now(), 'dus_aktual' => 2, 'net_kg_keluar' => 20]);
        $pending = $this->reserve($this->cage(), 4, ['picked_at' => now(), 'dus_aktual' => 4, 'net_kg_keluar' => 40]);
        $this->reserve($this->cage(), 1, ['gateout_at' => today()->subSecond(), 'net_kg_keluar' => 10]);
        $this->reserve($this->cage(), 1, ['gateout_at' => today()->addDay(), 'net_kg_keluar' => 10]);
        $before = $this->stockSnapshot();

        $widget = Livewire::test(ActivityTimelineWidget::class)
            ->assertViewHas('movements', function ($movements) {
                $this->assertSame(2, $movements['in']['cages']);
                $this->assertSame(1, $movements['in']['orders']);
                $this->assertSame(150.0, $movements['in']['kg']);
                $this->assertSame(1, $movements['out']['cages']);
                $this->assertSame(1, $movements['out']['orders']);
                $this->assertSame(50.0, $movements['out']['kg']);
                $this->assertSame([['name' => $this->customer->nama, 'cages' => 1, 'kg' => 50.0]], $movements['out']['customers']);

                return true;
            })->assertDontSee('Terbaru ke terlama')->assertDontSee('Penerimaan selesai hari ini')->assertDontSee('WIB');
        $this->assertSame($before, $this->stockSnapshot());
        $pending->update(['gateout_at' => now()]);
        $widget->call('$refresh')->assertViewHas('movements', fn ($movements) => $movements['out']['kg'] === 90.0 && $movements['out']['cages'] === 2);
    }

    public function test_daily_movement_has_empty_states_and_separate_customer_totals(): void
    {
        Livewire::test(ActivityTimelineWidget::class)->assertSee('Belum ada barang masuk hari ini.')
            ->assertSee('Belum ada barang keluar hari ini.')
            ->assertViewHas('movements', fn ($movements) => $movements['in']['cages'] === 0 && $movements['out']['orders'] === 0);
        $other = Customer::create(['kode' => 'F02', 'nama' => 'Pelanggan Kedua']);
        $this->cage(['tgl_masuk' => today(), 'net_kg' => 100]);
        $this->cage(['tgl_masuk' => today(), 'customer_id' => $other->id, 'net_kg' => 200]);
        Livewire::test(ActivityTimelineWidget::class)->assertViewHas('movements', function ($movements) {
            $this->assertSame(300.0, $movements['in']['kg']);
            $this->assertCount(2, $movements['in']['customers']);
            $this->assertSame('Pelanggan Kedua', $movements['in']['customers'][0]['name']);
            $this->assertSame(200.0, $movements['in']['customers'][0]['kg']);

            return true;
        });
    }

    public function test_home_has_three_operational_cards_separate_occupancy_and_no_charts_or_period_filter(): void
    {
        $widget = Livewire::test(HomeOperationalWidget::class)->assertSee('Menunggu peletakan')->assertSee('Menunggu pemuatan')->assertSee('Peringatan operasional')->assertSee('Okupansi gudang')->assertSee('Perlu perhatian')->assertSee('Tidak ada kasus yang perlu ditindaklanjuti')->assertDontSee('Kapasitas terpakai saat ini');
        $this->assertSame(3, substr_count($widget->html(), 'wms-stat-icon-badge'));
        $widgets = (new Dashboard)->getWidgets();
        $this->assertContains(HomeOperationalWidget::class, $widgets);
        $this->assertNotContains(GoodsFlowChartWidget::class, $widgets);
        $this->assertNotContains(WarehouseActivityChartWidget::class, $widgets);
        $this->get(Dashboard::getUrl())->assertOk()->assertSee('Lihat grafik')->assertDontSee('aria-label="Periode dashboard"', false);
    }

    public function test_waiting_counts_include_old_tasks_partial_returns_and_weighed_loading(): void
    {
        $this->cage(['status' => 'PENDING', 'location_id' => null, 'tgl_masuk' => today()->subMonths(3)]);
        $this->cage(['status' => 'PARTIAL', 'location_id' => null, 'return_pending_at' => now()]);
        $this->reserve($this->cage());
        $this->reserve($this->cage(), 5, ['picked_at' => now(), 'admin_weighed_at' => now(), 'dus_aktual' => 5, 'net_kg_keluar' => 50]);
        $this->reserve($this->cage(), 5, ['picked_at' => now(), 'gateout_at' => now(), 'dus_aktual' => 5, 'net_kg_keluar' => 50]);
        $stats = app(HomeSummaryService::class)->snapshot();
        $this->assertSame(2, $stats['waiting_putaway']);
        $this->assertSame(2, $stats['waiting_loading']);
    }

    public function test_warning_cages_are_deduplicated_and_late_exits_are_separate(): void
    {
        $temporary = Product::create(['customer_id' => $this->customer->id, 'kode' => 'UNKNOWN', 'deskripsi' => 'Belum diketahui', 'uom' => 'dus', 'is_temporary' => true]);
        $this->cage(['product_id' => $temporary->id, 'expiry_date' => today()->subDay()]);
        $this->cage(['product_id' => $temporary->id, 'status' => 'PENDING', 'location_id' => null]);
        $this->cage(['product_id' => $temporary->id, 'status' => 'OUT', 'expiry_date' => today()->subDay(), 'jumlah_dus_sisa' => 0, 'net_kg' => 0]);
        $late = $this->reserve($this->cage(), 5, ['picked_at' => now()->subHours(3), 'dus_aktual' => 5, 'net_kg_keluar' => 50]);
        $stats = app(HomeSummaryService::class)->snapshot();
        $this->assertSame(2, $stats['warning_cages']);
        $this->assertSame(1, $stats['late_exits']);
        $this->assertSame(3, $stats['warnings']);
        $this->get(Dashboard::getUrl())->assertOk()->assertSeeInOrder([
            'Pengambilan belum dikonfirmasi keluar gudang',
            'wms-home-overview',
            'home-attention-heading',
            'Tugas Forklift',
        ]);
        $late->update(['gateout_at' => now()]);
        $this->assertSame(2, app(HomeSummaryService::class)->snapshot()['warnings']);
    }

    public function test_home_occupancy_switches_between_location_fill_mixed_and_capacity_modes_on_refresh(): void
    {
        $cage = $this->cage();
        $this->cage(['location_id' => $cage->location_id]); // Two cages in one location, one empty fixture location.
        // Legacy rack locations may have no capacity until the warehouse maps them.
        Location::where('chamber', 'AUDIT')->update(['location_type' => 'rack', 'kapasitas' => null]);
        Location::create(['kode' => 'BLOCKED', 'chamber' => '1', 'kapasitas' => 100, 'status' => 'blocked']);
        $widget = Livewire::test(HomeOperationalWidget::class)
            ->assertSee('lokasi terisi')->assertSee('1 terisi · 1 kosong')
            ->assertSeeHtml('aria-label="Lokasi gudang terisi"')
            ->assertSeeHtml('aria-valuetext="1 dari 2 lokasi terisi"')
            ->assertSeeHtml('aria-valuenow="50"')->assertDontSee('Di luar hitungan:');
        $this->assertSame('locations', $widget->instance()->operationalSummary['occupancy_mode']);

        Location::whereKey($cage->location_id)->update(['kapasitas' => 4]);
        $widget->call('$refresh')->assertSee('50%')->assertSee('Di luar hitungan: 1 lokasi tanpa batas')
            ->assertSeeHtml('aria-label="Kapasitas gudang terpakai"');
        $this->assertSame('capacity', $widget->instance()->operationalSummary['occupancy_mode']);

        Location::whereNull('kapasitas')->update(['kapasitas' => 6]);
        $widget->call('$refresh')->assertSee('20%')->assertDontSee('Di luar hitungan:')->assertDontSee('lokasi terisi');
        $this->assertSame(0, $widget->instance()->operationalSummary['occupancy_unlimited_locations']);
    }

    public function test_home_occupancy_has_no_misleading_percentage_when_no_locations_or_capacity_exist(): void
    {
        $this->actingAs(User::factory()->supervisor()->create());
        $widget = Livewire::test(HomeOperationalWidget::class)->assertSee('Belum ada lokasi aktif')
            ->assertDontSeeHtml('role="progressbar"');
        $location = Location::create(['kode' => 'EMPTY', 'chamber' => '1', 'location_type' => 'rack', 'kapasitas' => null]);
        $widget->call('$refresh')->assertSee('0 terisi · 1 kosong')->assertSeeHtml('aria-valuetext="0 dari 1 lokasi terisi"');
        Location::whereKey($location->id)->update(['kapasitas' => 0]);
        $widget->call('$refresh')->assertSee('Kapasitas belum tersedia')->assertDontSeeHtml('role="progressbar"');
        Location::whereKey($location->id)->update(['status' => 'blocked']);
        $widget->call('$refresh')->assertSee('Belum ada lokasi aktif')->assertDontSeeHtml('role="progressbar"');
    }

    public function test_occupancy_uses_the_same_physical_capacity_as_reports(): void
    {
        $location = Location::create(['kode' => '1-01-01', 'chamber' => '1']);
        $this->cage(['location_id' => $location->id]);
        $this->cage(['location_id' => $location->id]);
        Location::where('chamber', 'AUDIT')->update(['status' => 'blocked']);
        $this->assertSame(25.0, app(HomeSummaryService::class)->snapshot()['occupancy']);
        Livewire::test(HomeOperationalWidget::class)->assertSeeHtml('aria-valuenow="25"');
    }

    public function test_attention_combines_cases_in_pages_of_five_without_expiry_or_duplicate_banners(): void
    {
        $this->withoutVite();
        $temporary = Product::create(['customer_id' => $this->customer->id, 'kode' => 'UNKNOWN', 'deskripsi' => 'Belum diketahui', 'uom' => 'dus', 'is_temporary' => true]);
        $departures = collect([4, 3])->map(fn ($hours) => $this->reserve($this->cage(), 1, ['picked_at' => now()->subHours($hours)]));
        $skus = collect([30, 24, 23, 3, 2])->map(function ($hours) use ($temporary) {
            $cage = $this->cage(['product_id' => $temporary->id]);
            $cage->forceFill(['created_at' => now()->subHours($hours)])->save();

            return $cage;
        });
        $reviews = collect([2, 1])->map(fn ($days) => $this->reserve($this->cage(), 1, [
            'picked_at' => now()->subDays(4), 'gateout_at' => now()->subDays(3),
            'gateout_recorded_at' => now()->subDays($days), 'gateout_invoice_review' => true,
        ]));
        $invoice = Invoice::create(['customer_id' => $this->customer->id, 'metode' => 'QA', 'periode_awal' => today()->startOfMonth(), 'periode_akhir' => today()->endOfMonth(), 'status' => 'terbit', 'subtotal' => 100, 'total' => 100, 'ppn' => 0]);
        InvoiceLine::create(['invoice_id' => $invoice->id, 'cage_id' => $reviews->first()->cage_id, 'jenis_baris' => 'sewa_harian', 'periode_akhir' => today()->endOfMonth(), 'deskripsi' => 'Sewa tercatat', 'qty' => 1, 'satuan' => 'kg', 'tarif' => 100, 'jumlah' => 100]);
        $this->cage(['expiry_date' => today()->addDay()]);
        $this->cage(['expiry_date' => today()->subDay()]);
        $this->reserve($this->cage(), 1, ['picked_at' => now()->subMinutes(15)]);
        $this->reserve($this->cage(), 1, ['picked_at' => now()->subDays(3), 'gateout_at' => now(), 'gateout_invoice_review' => true, 'gateout_invoice_reviewed_at' => now()]);
        $before = $this->stockSnapshot();
        $widget = Livewire::test(HomeOperationalWidget::class)->assertSee('Menampilkan 5 dari 7 kasus')
            ->assertDontSee('Mendekati kedaluwarsa')->assertDontSee('Mendekati Expiry')->assertDontSeeHtml('<details')
            ->assertDontSee('Pengambilan belum dikonfirmasi')->assertDontSee('Konfirmasi keluar');
        $this->assertSame(['sku-'.$skus[0]->id, 'sku-'.$skus[1]->id, 'review-'.$reviews[0]->id, 'review-'.$reviews[1]->id, 'sku-'.$skus[2]->id], $widget->instance()->attentionSummary['items']->pluck('key')->all());
        $this->assertSame(['Lewat 24 jam', 'Lewat 24 jam', 'Supervisor', 'Supervisor', 'Dalam 24 jam'], $widget->instance()->attentionSummary['items']->pluck('status')->all());
        $widget->assertSee($invoice->no)->assertDontSee('Invoice lama tidak diubah otomatis');
        $widget->assertSeeHtml('href="'.ScanGateOut::getUrl(['review' => $reviews->first()->id]).'#invoice-review-case-'.$reviews->first()->id.'"');
        $widget->call('showAttentionPage', 2)->assertSee('Menampilkan 2 dari 7 kasus');
        $this->assertSame(['sku-'.$skus[3]->id, 'sku-'.$skus[4]->id], $widget->instance()->attentionSummary['items']->pluck('key')->all());
        $widget->call('showAttentionPage', 999);
        $this->assertSame(2, $widget->instance()->attentionSummary['page']);
        $this->assertSame($before, $this->stockSnapshot());
        $this->assertSame(100.0, (float) $invoice->fresh()->total);
        $this->get(Dashboard::getUrl())->assertOk()->assertSeeInOrder(['kent-gateout-reminder', 'wms-home-overview'], false)
            ->assertSee('Pengambilan belum dikonfirmasi keluar gudang (2)')->assertDontSee('wms-gateout-alert', false)->assertSee('Mendekati Expiry');

        foreach ($departures as $pick) {
            $pick->update(['gateout_at' => now()]);
        }
        foreach ($skus as $cage) {
            $cage->update(['product_id' => $this->product->id]);
        }
        $widget->call('$refresh')->assertSee('Menampilkan 2 dari 2 kasus');
        $this->assertSame(1, $widget->instance()->attentionSummary['page']);
        foreach ($reviews as $pick) {
            $pick->update(['gateout_invoice_reviewed_at' => now()]);
        }
        $widget->call('$refresh')->assertSee('Tidak ada kasus yang perlu ditindaklanjuti');
        $this->assertSame(0, $widget->instance()->attentionSummary['total']);
    }

    public function test_attention_priority_refreshes_when_sku_reaches_deadline_and_keeps_unknown_dates(): void
    {
        $temporary = Product::create(['customer_id' => $this->customer->id, 'kode' => 'UNKNOWN', 'deskripsi' => 'Belum diketahui', 'uom' => 'dus', 'is_temporary' => true]);
        $sku = $this->cage(['product_id' => $temporary->id]);
        $sku->forceFill(['created_at' => now()->subHours(24)->addSecond()])->save();
        $unknownDate = $this->cage(['product_id' => $temporary->id]);
        $unknownDate->forceFill(['created_at' => null])->save();
        $review = $this->reserve($this->cage(), 1, ['gateout_at' => now()->subDay(), 'gateout_recorded_at' => now(), 'gateout_invoice_review' => true]);
        $widget = Livewire::test(HomeOperationalWidget::class);
        $this->assertSame('review-'.$review->id, $widget->instance()->attentionSummary['items']->first()['key']);
        $this->assertContains('sku-'.$unknownDate->id, $widget->instance()->attentionSummary['items']->pluck('key')->all());
        $this->travel(1)->seconds();
        $widget->call('$refresh');
        $this->assertSame(['sku-'.$sku->id, 'review-'.$review->id, 'sku-'.$unknownDate->id], $widget->instance()->attentionSummary['items']->pluck('key')->all());
        $this->assertSame('Lewat 24 jam', $widget->instance()->attentionSummary['items']->first()['status']);
    }

    public function test_supervisor_home_warns_after_the_configured_calendar_limit_and_clears_after_unstacking(): void
    {
        $this->actingAs(User::factory()->supervisor()->create());
        $cell = Location::create(['kode' => 'UJI-A01', 'chamber' => 'UJI']);
        $oldStock = ['location_id' => $cell->id, 'tgl_masuk' => today()->subDays(100)];
        $bottom = $this->cage($oldStock + ['stack_position' => 1, 'placed_at' => today()->subDays(80), 'status' => 'PARTIAL']);
        $blocker = $this->cage($oldStock + ['stack_position' => 2, 'placed_at' => today()->subDays(30)->setTime(22, 0)]);
        $widget = Livewire::test(HomeOperationalWidget::class)->assertDontSee('Cage tertimbun lama');
        $this->assertSame(0, $widget->instance()->attentionSummary['total']);

        $this->travel(1)->day();
        $before = $this->stockSnapshot();
        $widget->call('$refresh')->assertSee('Cage tertimbun lama')->assertSee($bottom->cage_id)
            ->assertSee($cell->kode)->assertSee('31 hari')->assertDontSee($blocker->cage_id)
            ->assertSeeHtml('href="'.CageResource::getUrl('view', ['record' => $bottom->id]).'"')
            ->assertSee('Menampilkan 1 dari 1 kasus');
        $this->get(Dashboard::getUrl())->assertOk()->assertSee('Cage tertimbun lama');
        $this->followingRedirects()->get(CageResource::getUrl('view', ['record' => $bottom->id]))->assertOk()->assertSee($bottom->cage_id);
        $this->assertSame($before, $this->stockSnapshot());

        Setting::current()->update(['max_buried_days' => 31]);
        $widget->call('$refresh')->assertDontSee('Cage tertimbun lama');
        Setting::current()->update(['max_buried_days' => 30]);
        $widget->call('$refresh')->assertSee('Cage tertimbun lama');

        $this->actingAs(User::factory()->admin()->create());
        Livewire::test(HomeOperationalWidget::class)->assertDontSee('Cage tertimbun lama')
            ->assertSeeHtml('aria-label="0 kasus perlu perhatian"');
        $this->get(Dashboard::getUrl())->assertOk()->assertDontSee('Cage tertimbun lama');

        $this->actingAs(User::factory()->supervisor()->create());
        $blocker->update(['status' => 'PICKED', 'location_id' => null]);
        $this->cage($oldStock + ['stack_position' => 2, 'placed_at' => now()]);
        $widget->call('$refresh')->assertDontSee('Cage tertimbun lama')->assertSee('Tidak ada kasus yang perlu ditindaklanjuti');
    }

    public function test_buried_warnings_count_each_physical_cage_once_and_paginate_legacy_stacks(): void
    {
        $this->actingAs(User::factory()->supervisor()->create());
        $cell = Location::create(['kode' => 'UJI-A02', 'chamber' => 'UJI']);
        $legacy = ['location_id' => $cell->id, 'stack_position' => null, 'tgl_masuk' => today()->subDays(90)];
        $stack = collect(range(47, 41))->map(fn ($days) => $this->cage($legacy + ['placed_at' => today()->subDays($days)]));
        $departed = $this->cage($legacy + ['placed_at' => today()->subDays(40), 'status' => 'OUT']);
        $review = $this->reserve($this->cage(), 1, ['gateout_at' => now()->subDay(), 'gateout_recorded_at' => now(), 'gateout_invoice_review' => true]);
        $widget = Livewire::test(HomeOperationalWidget::class)->assertSee('Menampilkan 5 dari 7 kasus')
            ->assertSeeHtml('aria-label="7 kasus perlu perhatian"')->assertDontSee($departed->cage_id)
            ->assertDontSee('Tagihan lama perlu ditinjau');
        $links = $widget->instance()->attentionSummary['items']->pluck('url');
        $widget->call('showAttentionPage', 2)->assertSee('Menampilkan 2 dari 7 kasus')
            ->assertSeeInOrder(['Cage tertimbun lama', 'Tagihan lama perlu ditinjau']);
        $links->push($widget->instance()->attentionSummary['items']->first()['url']);
        $this->assertEqualsCanonicalizing(
            $stack->take(6)->map(fn ($cage) => CageResource::getUrl('view', ['record' => $cage->id]))->all(),
            $links->all(),
        );

        $stack->last()->update(['status' => 'PICKED']);
        $review->update(['gateout_invoice_reviewed_at' => now()]);
        $widget->call('$refresh')->assertSee('Menampilkan 5 dari 5 kasus')->assertDontSee('Kasus berikutnya');
        $this->assertSame(1, $widget->instance()->attentionSummary['page']);
    }

    public function test_stock_report_defaults_to_all_active_stock_and_can_still_filter_dates(): void
    {
        $old = $this->cage(['tgl_masuk' => today()->subYears(2)]);
        $recent = $this->cage();
        $out = $this->cage(['status' => 'OUT', 'jumlah_dus_sisa' => 0, 'net_kg' => 0]);
        $page = Livewire::test(LaporanStockByLocation::class)->assertSet('reportPeriod', 'all')->assertCanSeeTableRecords([$old, $recent])->assertCanNotSeeTableRecords([$out]);
        $this->assertSame(2.0, $page->instance()->getReportSummary()['Total Cage']);
        $analytics = $page->instance()->getReportAnalytics();
        $this->assertEquals(2, array_sum(array_column($analytics['line'], 'value')));
        $page->set('reportPeriod', 'week')->assertCanSeeTableRecords([$recent])->assertCanNotSeeTableRecords([$old]);
        $page->set('reportPeriod', 'all')->searchTable($old->cage_id)->assertCanSeeTableRecords([$old])->assertCanNotSeeTableRecords([$recent]);
        $this->assertSame([$old->id], $page->instance()->getFilteredTableQuery()->pluck('id')->all());
    }

    public function test_exit_totals_and_charts_use_actual_exit_time_and_ignore_pending_picks(): void
    {
        $exited = $this->reserve($this->cage(), 3, ['picked_at' => now()->subDays(10), 'gateout_at' => now(), 'dus_aktual' => 3, 'net_kg_keluar' => 30]);
        $pending = $this->reserve($this->cage(), 4, ['picked_at' => now(), 'dus_aktual' => 4, 'net_kg_keluar' => 40]);
        $past = $this->reserve($this->cage(), 5, ['picked_at' => now()->subDays(11), 'gateout_at' => now()->subDays(10), 'dus_aktual' => 5, 'net_kg_keluar' => 50]);
        $before = $this->stockSnapshot();
        $page = Livewire::test(LaporanOutbound::class)->set('reportPeriod', 'week')->assertCanSeeTableRecords([$exited])->assertCanNotSeeTableRecords([$pending, $past]);
        $this->assertSame(30.0, $page->instance()->getReportSummary()['Berat Keluar (kg)']);
        $this->assertEquals(3, array_sum(array_column($page->instance()->getReportAnalytics()['line'], 'value')));
        $overview = Livewire::test(OperationalOverviewWidget::class, ['filters' => ['period' => '7d']])->instance()->computeStats();
        $flow = Livewire::test(GoodsFlowChartWidget::class, ['filters' => ['period' => '7d']])->instance()->computeSeries();
        $activity = Livewire::test(WarehouseActivityChartWidget::class, ['filters' => ['period' => '7d']])->instance()->computeSeries();
        $this->assertSame(30.0, $overview['berat_keluar']['current']);
        $this->assertEquals(30, array_sum($flow['keluar']));
        $this->assertSame(1, array_sum($activity['picks']));
        $this->assertSame($before, $this->stockSnapshot(), 'Membaca ulang ringkasan tidak mengurangi atau mencatat stok ulang.');
    }

    public function test_outbound_and_chart_period_boundaries_match_for_week_month_and_year(): void
    {
        $page = Livewire::test(LaporanOutbound::class);
        foreach (['week' => DashboardPeriod::WEEK, 'month' => DashboardPeriod::MONTH, 'year' => DashboardPeriod::YEAR] as $report => $chart) {
            $page->set('reportPeriod', $report);
            $this->assertSame($chart->start()->toDateString(), $page->instance()->reportPeriodStart()->toDateString());
        }
    }

    public function test_outbound_date_filter_uses_departure_instead_of_pick_time(): void
    {
        $pick = $this->reserve($this->cage(), 3, ['picked_at' => now()->subDays(2), 'gateout_at' => now(), 'dus_aktual' => 3, 'net_kg_keluar' => 30]);
        Livewire::test(LaporanOutbound::class)->filterTable('picked_at', ['dari' => today()->toDateString(), 'sampai' => today()->toDateString()])->assertCanSeeTableRecords([$pick]);
    }

    public function test_charts_are_accessible_from_reports_with_reactive_period_and_role_guards(): void
    {
        $this->get(LaporanStockByLocation::getUrl())->assertOk()->assertSee(LaporanGrafik::getUrl(), false);
        Livewire::test(LaporanGrafik::class)->assertSet('filters.period', '7d')->set('filters.period', '30d')->assertSet('filters.period', '30d');
        $this->assertContains(GoodsFlowChartWidget::class, (new LaporanGrafik)->getWidgets());
        foreach ([User::factory()->forkliftDriver()->create(), User::factory()->gateSecurity()->create()] as $user) {
            $this->actingAs($user);
            $this->assertFalse(HomeOperationalWidget::canView());
            $this->assertFalse(LaporanGrafik::canAccess());
            $this->get(LaporanGrafik::getUrl())->assertForbidden();
        }
    }

    public function test_attention_refreshes_stock_lists_and_keeps_weighed_dock_issues_visible(): void
    {
        $cage = $this->cage();
        $page = Livewire::test(AttentionWidget::class);
        $cage->update(['expiry_date' => today()->subDay()]);
        $page->call('refreshSnapshot')->assertSee($cage->cage_id);
        $pick = $this->reserve($this->cage(), 5, ['picked_at' => now(), 'admin_weighed_at' => now()]);
        $pick->issues()->create(['reason' => 'Kendala muat perlu diperiksa', 'event_id' => (string) Str::uuid(),
            'payload_hash' => str_repeat('a', 64), 'device_id' => (string) Str::uuid(), 'user_id' => auth()->id(),
            'cage_id' => $pick->cage_id, 'cage_code' => $pick->cage->cage_id, 'order_no' => $pick->outboundOrder->no, 'occurred_at' => now()]);
        $page->call('refreshSnapshot');
        $attention = $page->instance()->forkliftAttention;
        $this->assertSame(1, $attention['issues']);
        $this->assertTrue($attention['tasks']->contains('id', $pick->id));
    }

    public function test_forklift_summary_shows_unclaimed_putaway_return_pick_and_loading_until_finished(): void
    {
        $putaway = $this->cage(['status' => 'PENDING', 'location_id' => null, 'placed_at' => null]);
        $return = $this->cage(['status' => 'PARTIAL', 'return_pending_at' => now()]);
        $pick = $this->reserve($this->cage());
        $loading = $this->reserve($this->cage(), 5, ['room_prepared_at' => now()]);
        $pick->outboundOrder->update(['zoned_workflow' => true]);
        $loading->outboundOrder->update(['zoned_workflow' => true]);
        $before = $this->stockSnapshot();

        $widget = Livewire::test(AttentionWidget::class)->assertSee('Belum diambil')
            ->assertSee('Peletakan')->assertSee('Pengembalian sisa')->assertSee('Pengambilan')->assertSee('Pemuatan');
        $summary = $widget->instance()->forkliftAttention;
        $this->assertSame(4, $summary['total']);
        $this->assertSame(0, $summary['claimed']);
        $this->assertSame(0, $summary['issues']);
        $this->assertEqualsCanonicalizing(['putaway-'.$putaway->id, 'putaway-'.$return->id, 'pick-'.$pick->id, 'pick-'.$loading->id], $summary['tasks']->pluck('key')->all());
        $this->assertEqualsCanonicalizing(['Peletakan', 'Pengembalian sisa', 'Pengambilan', 'Pemuatan'], $summary['tasks']->pluck('type')->all());
        $this->assertSame($before, $this->stockSnapshot());

        $putaway->update(['status' => 'STORED', 'placed_at' => now()]);
        $return->update(['return_pending_at' => null]);
        $pick->update(['picked_at' => now(), 'gateout_at' => now()]);
        $loading->update(['picked_at' => now(), 'gateout_at' => now()]);
        $widget->call('refreshSnapshot')->assertSee('Tidak ada tugas Forklift yang belum selesai.');
        $this->assertSame(0, $widget->instance()->forkliftAttention['total']);
    }

    public function test_forklift_summary_limits_combined_tasks_to_five_and_counts_putaway_claims(): void
    {
        $operator = User::factory()->forkliftDriver()->create(['name' => 'Operator Peletakan']);
        foreach (range(1, 6) as $index) {
            $putaway = $this->cage(['status' => 'PENDING', 'location_id' => null, 'placed_at' => null]);
            $pick = $this->reserve($this->cage());
            if ($index === 1) {
                $putaway->update(['putaway_claim_token' => (string) Str::uuid(), 'putaway_device_id' => (string) Str::uuid(), 'putaway_user_id' => $operator->id, 'putaway_claimed_at' => now()]);
                $claimedKey = 'putaway-'.$putaway->id;
                $pick->forceFill(['created_at' => now()->subHours(2)])->save();
                $oldestKey = 'pick-'.$pick->id;
            }
        }

        $widget = Livewire::test(AttentionWidget::class)->assertSee('Operator Peletakan')->assertSee('5 dari 12 tugas belum selesai');
        $summary = $widget->instance()->forkliftAttention;
        $this->assertSame(12, $summary['total']);
        $this->assertSame(1, $summary['claimed']);
        $this->assertCount(5, $summary['tasks']);
        $this->assertSame($claimedKey, $summary['tasks']->first()['key']);
        $this->assertSame($oldestKey, $summary['tasks']->get(1)['key']);
    }
}
