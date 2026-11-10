<?php

namespace Tests\Feature;

use App\Filament\Pages\LaporanInbound;
use App\Filament\Pages\LaporanStockByLocation;
use App\Models\InboundOrder;
use Barryvdh\DomPDF\Facade\Pdf;
use Filament\Actions\Exports\Enums\ExportFormat;
use Livewire\Livewire;
use Tests\Feature\Support\StockAuditTestCase;

class ReportPeriodSummaryTest extends StockAuditTestCase
{
    public function test_stock_totals_include_all_pages_and_follow_period_search_and_reservations(): void
    {
        for ($i = 0; $i < 13; $i++) {
            $cage = $this->cage(['tgl_masuk' => today()->subDays($i < 11 ? 1 : 60)]);
            $this->reserve($cage, $i === 0 ? 15 : 4);
        }
        $page = Livewire::test(LaporanStockByLocation::class)->set('reportPeriod', 'month')->set('tableRecordsPerPage', 10);
        $this->assertSame(['Total Cage' => 11.0, 'Total Dus' => 110.0, 'Berat Sisa (kg)' => 1100.0, 'Dus Direservasi' => 55.0, 'Dus Bebas Reservasi' => 60.0], $page->instance()->getReportSummary());
        $page->set('reportPeriod', 'quarter');
        $this->assertSame(13.0, $page->instance()->getReportSummary()['Total Cage']);
        $page->searchTable('F01-13');
        $this->assertSame(1.0, $page->instance()->getReportSummary()['Total Cage']);
        $page->set('reportPeriod', 'week');
        $this->assertSame(0.0, $page->instance()->getReportSummary()['Total Cage']);
    }

    public function test_period_boundaries_and_future_orders_are_consistent_for_table_and_export(): void
    {
        $included = InboundOrder::create(['customer_id' => $this->customer->id, 'tanggal' => today()->subDays(6)]);
        $excluded = InboundOrder::create(['customer_id' => $this->customer->id, 'tanggal' => today()->subDays(7)]);
        $future = InboundOrder::create(['customer_id' => $this->customer->id, 'tanggal' => today()->addDay()]);
        $page = Livewire::test(LaporanInbound::class)->set('reportPeriod', 'week')
            ->assertCanSeeTableRecords([$included])->assertCanNotSeeTableRecords([$excluded, $future]);
        $ids = $page->instance()->getFilteredTableQuery()->pluck('id')->all();
        $this->assertContains($included->id, $ids);
        $this->assertNotContains($excluded->id, $ids);
        Pdf::shouldReceive('loadView')->once()->with('pdf.laporan-inbound', \Mockery::on(fn ($data) => $data['rows']->pluck('id')->all() === $ids))->andReturnSelf();
        Pdf::shouldReceive('setPaper')->once()->andReturnSelf();
        Pdf::shouldReceive('output')->once()->andReturn('%PDF-test');
        $page->callTableAction('exportPdf')->assertFileDownloaded();
        $page->call('mountTableAction', 'export', null, ['format' => 'csv']);
        $this->assertSame([ExportFormat::Csv], $page->instance()->getMountedTableAction()->getFormats());
    }
}
