<?php

namespace Tests\Feature;

use App\Filament\Pages\LaporanAgingStock;
use App\Filament\Pages\LaporanInbound;
use App\Filament\Pages\LaporanMovementLog;
use App\Filament\Pages\LaporanOkupansi;
use App\Filament\Pages\LaporanOutbound;
use App\Filament\Pages\LaporanPiutang;
use App\Filament\Widgets\GoodsFlowChartWidget;
use App\Filament\Widgets\OperationalOverviewWidget;
use App\Filament\Widgets\WarehouseActivityChartWidget;
use App\Filament\Widgets\WarehouseSummaryWidget;
use App\Models\Cage;
use App\Models\CageLocationMovement;
use App\Models\InboundOrder;
use App\Models\Invoice;
use App\Models\Location;
use App\Models\Setting;
use App\Models\StockMovement;
use Livewire\Livewire;
use Tests\Feature\Support\StockAuditTestCase;

class ReportAuditFixesTest extends StockAuditTestCase
{
    public function test_outbound_search_finds_asset_code_case_insensitively(): void
    {
        $cage = $this->cage();
        $pick = $this->reserve($cage, 2, ['gateout_at' => now(), 'picked_at' => now(), 'dus_aktual' => 2, 'net_kg_keluar' => 20]);
        Livewire::test(LaporanOutbound::class)->searchTable(strtolower($cage->cage_id))->assertCanSeeTableRecords([$pick])->assertCountTableRecords(1);
    }

    public function test_old_active_stock_and_receivables_are_included_by_default(): void
    {
        $this->cage(['tgl_masuk' => today()->subDays(400)]);
        Invoice::create(['customer_id' => $this->customer->id, 'status' => 'terbit', 'metode' => 'per_palet_periode', 'tanggal' => today()->subDays(400), 'periode_awal' => today()->subDays(430), 'periode_akhir' => today()->subDays(400), 'jatuh_tempo' => today()->subDays(400), 'subtotal' => 100000, 'diskon' => 0, 'ppn' => 0, 'total' => 100000]);
        foreach ([LaporanAgingStock::class, LaporanPiutang::class] as $class) {
            $page = Livewire::test($class)->assertSet('reportPeriod', 'all')->assertCountTableRecords(1);
            $this->assertArrayHasKey('all', $page->instance()->reportPeriodOptions());
            $page->set('reportPeriod', 'year')->assertCountTableRecords(0)->set('reportPeriod', 'all')->assertCountTableRecords(1);
        }
    }

    public function test_history_link_and_cycle_selector_distinguish_reused_assets(): void
    {
        $old = $this->cage(['status' => 'OUT', 'tgl_masuk' => today()->subDays(450), 'net_kg' => 0, 'jumlah_dus_sisa' => 0]);
        $new = $old->replicate();
        $new->status = 'STORED';
        $new->tgl_masuk = today()->subDays(400);
        $new->save();
        $movement = StockMovement::create(['cage_id' => $new->id, 'tipe' => 'IN', 'dus' => 10, 'net_kg' => 100, 'tanggal' => today()->subDays(400)]);
        $page = Livewire::withQueryParams(['cage' => $new->id])->test(LaporanMovementLog::class)->assertSet('reportPeriod', 'all')->assertCanSeeTableRecords([$movement]);
        $field = $page->instance()->getTableFiltersForm()->getFlatFields()['cage_id.value'];
        $options = $field->getSearchResultsForJs($new->cage_id);
        $labels = collect($options)->pluck('label')->all();
        $this->assertCount(2, $labels);
        $this->assertNotSame($labels[0], $labels[1]);
        $this->assertStringContainsString('Siklus #'.$new->id, $field->getOptionLabel());
        // Searching is bounded even when a physical cage has many historic cycles.
        foreach (range(1, 52) as $i) {
            $copy = $old->replicate();
            $copy->save();
        }
        $this->assertCount(50, $field->getSearchResultsForJs($new->cage_id));
    }

    public function test_unlimited_and_mixed_occupancy_keep_real_usage(): void
    {
        $cage = $this->cage();
        Location::whereKey($cage->location_id)->update(['location_type' => 'rack', 'kapasitas' => null]);
        $page = Livewire::test(LaporanOkupansi::class)->assertSee('Lokasi terisi');
        $analytics = $page->instance()->getReportAnalytics();
        $this->assertEquals(1, $analytics['metrics'][0]['value']);
        $this->assertEquals(1, $analytics['bars'][0]['value']);
        $this->assertSame('cage', $analytics['barUnit']);
        Livewire::test(WarehouseSummaryWidget::class)->assertSee('1 lokasi terisi')->assertSee('1 cage tersimpan');
        Livewire::test(OperationalOverviewWidget::class)->assertSee('Lokasi terisi')->assertDontSeeHtml('aria-label="Okupansi Keseluruhan"');
        $this->cage();
        Setting::current()->update(['max_stack_height' => 4]);
        $summary = Livewire::test(LaporanOkupansi::class)->instance()->getOccupancySummary();
        $this->assertSame(25.0, $summary['persen']);
        $this->assertSame(1, $summary['unlimited']);
        $this->assertSame(2, $summary['occupied']);
    }

    public function test_weight_chart_retains_two_decimals_in_values_and_tooltips(): void
    {
        $cage = $this->cage();
        StockMovement::create(['cage_id' => $cage->id, 'tipe' => 'IN', 'dus' => 10, 'net_kg' => 123.45, 'tanggal' => today(), 'ref_type' => InboundOrder::class, 'ref_id' => $this->inbound->id]);
        Livewire::test(LaporanInbound::class)->assertSeeHtml('data-report-tooltip-value="123,45 kg"')->assertSeeHtml('>123,45</strong>');
    }

    public function test_pdf_uses_table_order_and_clamps_page_after_results_shrink(): void
    {
        $cage = $this->cage();
        foreach ([today()->subDay(), today()] as $date) {
            StockMovement::create(['cage_id' => $cage->id, 'tipe' => 'IN', 'dus' => 1, 'net_kg' => 10, 'tanggal' => $date]);
        }
        $page = Livewire::test(LaporanMovementLog::class);
        $expected = $page->instance()->getTableRecords()->pluck('id')->all();
        $actual = (new \ReflectionMethod(LaporanMovementLog::class, 'getBoundedPdfRows'))->invoke($page->instance())->pluck('id')->all();
        $this->assertSame($expected, $actual);
        foreach (range(1, 5) as $i) {
            InboundOrder::create(['customer_id' => $this->customer->id, 'tanggal' => today()]);
        }
        $page = Livewire::test(LaporanInbound::class)->set('tableRecordsPerPage', 5)->call('setPage', 2);
        InboundOrder::latest('id')->first()->delete();
        $page->call('$refresh');
        $records = $page->instance()->getTableRecords();
        $this->assertSame(1, $records->currentPage());
        $this->assertCount(5, $records);
    }

    public function test_location_history_resets_when_cycle_changes_and_clamps_after_delete(): void
    {
        $a = $this->cage();
        $b = $this->cage();
        foreach ([[$a, 11], [$b, 1]] as [$cage, $total]) {
            foreach (range(1, $total) as $i) {
                CageLocationMovement::create(['cage_id' => $cage->id, 'from_location_id' => $a->location_id, 'to_location_id' => $b->location_id, 'to_position' => 1, 'user_id' => auth()->id(), 'reason' => 'Perpindahan uji']);
            }
        }
        $page = Livewire::test(LaporanMovementLog::class)->filterTable('cage_id', $a->id)->call('setPage', 2, 'movesPage');
        CageLocationMovement::where('cage_id', $a->id)->latest('id')->first()->delete();
        $page->call('$refresh');
        $this->assertSame(1, $page->instance()->locationMoves->currentPage());
        $page->filterTable('cage_id', $b->id);
        $this->assertSame(1, $page->instance()->locationMoves->currentPage());
        $this->assertCount(1, $page->instance()->locationMoves);
    }

    public function test_overview_aggregates_do_not_hydrate_cages_and_reads_preserve_stock(): void
    {
        $this->cage();
        $before = $this->stockSnapshot();
        $widget = Livewire::test(WarehouseActivityChartWidget::class, ['filters' => ['period' => '30d']])->instance();
        $hydrated = 0;
        $this->app['events']->listen('eloquent.retrieved: '.Cage::class, function () use (&$hydrated) {
            $hydrated++;
        });
        $series = $widget->computeSeries();
        $this->assertEquals(1, array_sum($series['cages']));
        $this->assertSame(0, $hydrated);
        Livewire::test(GoodsFlowChartWidget::class, ['filters' => ['period' => '1y']])->assertSuccessful();
        foreach ([LaporanInbound::class, LaporanOutbound::class, LaporanAgingStock::class, LaporanPiutang::class, LaporanMovementLog::class, LaporanOkupansi::class] as $class) {
            Livewire::test($class)->assertSuccessful();
        }
        $this->assertSame($before, $this->stockSnapshot());
    }
}
