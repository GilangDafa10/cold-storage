<?php

namespace Tests\Feature;

use App\DashboardPeriod;
use App\Filament\Pages\Dashboard;
use App\Filament\Pages\LaporanGrafik;
use App\Filament\Pages\LaporanOutbound;
use App\Filament\Pages\LaporanStockByLocation;
use App\Filament\Widgets\AttentionWidget;
use App\Filament\Widgets\GoodsFlowChartWidget;
use App\Filament\Widgets\HomeOperationalWidget;
use App\Filament\Widgets\OperationalOverviewWidget;
use App\Filament\Widgets\WarehouseActivityChartWidget;
use App\Models\Location;
use App\Models\Product;
use App\Models\User;
use App\Services\HomeSummaryService;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\Feature\Support\StockAuditTestCase;

class HomeReportsRevisionTest extends StockAuditTestCase
{
    public function test_home_has_four_operational_cards_and_no_charts_or_period_filter(): void
    {
        $widget = Livewire::test(HomeOperationalWidget::class)->assertSee('Menunggu peletakan')->assertSee('Menunggu pemuatan')->assertSee('Peringatan operasional')->assertSee('Okupansi gudang');
        $this->assertSame(4, substr_count($widget->html(), 'wms-stat-icon-badge'));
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
        $late->update(['gateout_at' => now()]);
        $this->assertSame(2, app(HomeSummaryService::class)->snapshot()['warnings']);
    }

    public function test_occupancy_uses_the_same_physical_capacity_as_reports(): void
    {
        $location = Location::create(['kode' => '1-01-01', 'chamber' => '1', 'kapasitas' => 4]);
        $this->cage(['location_id' => $location->id]);
        $this->cage(['location_id' => $location->id]);
        $this->assertSame(50.0, app(HomeSummaryService::class)->snapshot()['occupancy']);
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

        $widget = Livewire::test(AttentionWidget::class)->assertSee('Operator Peletakan')->assertSee('Menampilkan 5 dari 12 tugas belum selesai.');
        $summary = $widget->instance()->forkliftAttention;
        $this->assertSame(12, $summary['total']);
        $this->assertSame(1, $summary['claimed']);
        $this->assertCount(5, $summary['tasks']);
        $this->assertSame($claimedKey, $summary['tasks']->first()['key']);
        $this->assertSame($oldestKey, $summary['tasks']->get(1)['key']);
    }
}
