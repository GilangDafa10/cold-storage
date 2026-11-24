<?php

namespace Tests\Feature;

use App\Filament\Pages\LaporanOkupansi;
use App\Filament\Pages\LaporanOutbound;
use App\Filament\Pages\LaporanStockByLocation;
use App\Models\Location;
use App\Models\Pick;
use Livewire\Livewire;
use Tests\Feature\Support\StockAuditTestCase;

class ReportAnalyticsTest extends StockAuditTestCase
{
    public function test_charts_cover_every_filtered_page_and_follow_search_and_period(): void
    {
        for ($i = 0; $i < 13; $i++) {
            $this->cage(['tgl_masuk' => today()->subDays($i < 11 ? 1 : 60)]);
        }
        $page = Livewire::test(LaporanStockByLocation::class)->set('reportPeriod', 'month')->set('tableRecordsPerPage', 10);
        $analytics = $page->instance()->getReportAnalytics();
        $this->assertSame(11.0, $analytics['metrics'][0]['value']);
        $this->assertEquals(11, array_sum(array_column($analytics['bars'], 'value')));
        $this->assertEquals(11, array_sum(array_column($analytics['line'], 'value')));
        $page->set('reportPeriod', 'quarter');
        $this->assertEquals(13, array_sum(array_column($page->instance()->getReportAnalytics()['line'], 'value')));
        $page->searchTable('F01-13');
        $this->assertEquals(1, array_sum(array_column($page->instance()->getReportAnalytics()['bars'], 'value')));
        $page->set('reportPeriod', 'week');
        $analytics = $page->instance()->getReportAnalytics();
        $this->assertSame([], $analytics['bars']);
        $this->assertEquals(0, array_sum(array_column($analytics['line'], 'value')));
    }

    public function test_outbound_counts_orders_once_and_vehicle_filter_applies_to_charts(): void
    {
        $first = $this->reserve($this->cage(), 3, ['picked_at' => now(), 'gateout_at' => now(), 'dus_aktual' => 3, 'net_kg_keluar' => 30]);
        $first->outboundOrder->update(['no_kendaraan' => 'B 1234 UJI']);
        Pick::create([
            'outbound_id' => $first->outbound_id, 'outbound_line_id' => $first->outbound_line_id,
            'cage_id' => $this->cage()->id, 'dus_rencana' => 2, 'dus_aktual' => 2,
            'net_kg_keluar' => 20, 'picked_at' => now(), 'gateout_at' => now(),
        ]);
        $other = $this->reserve($this->cage(), 7, ['picked_at' => now(), 'gateout_at' => now(), 'dus_aktual' => 7, 'net_kg_keluar' => 70]);
        $other->outboundOrder->update(['no_kendaraan' => 'B 9999 UJI']);
        $page = Livewire::test(LaporanOutbound::class);
        $this->assertEquals(2, $page->instance()->getReportAnalytics()['metrics'][0]['value']);
        $page->filterTable('no_kendaraan', 'B 1234 UJI');
        $analytics = $page->instance()->getReportAnalytics();
        $this->assertEquals(1, $analytics['metrics'][0]['value']);
        $this->assertEquals(5, $analytics['metrics'][1]['value']);
        $this->assertEquals(5, array_sum(array_column($analytics['bars'], 'value')));
        $this->assertEquals(5, array_sum(array_column($analytics['line'], 'value')));
    }

    public function test_occupancy_uses_current_capacity_and_weighted_other_rooms_not_fake_history(): void
    {
        foreach (range(1, 5) as $room) {
            $location = Location::create(['kode' => 'ROOM-'.$room, 'chamber' => (string) $room, 'kapasitas' => 2, 'status' => 'normal']);
            $this->cage(['location_id' => $location->id]);
        }
        Location::where('chamber', 'AUDIT')->update(['status' => 'blocked']);
        $page = Livewire::test(LaporanOkupansi::class);
        $analytics = $page->instance()->getReportAnalytics();
        $this->assertEquals(12.5, $analytics['metrics'][0]['value']);
        $this->assertCount(4, $analytics['bars']);
        $this->assertEquals(12.5, $analytics['bars'][3]['value']);
        $this->assertEquals(5, array_sum(array_column($analytics['line'], 'value')));
        $this->assertEquals(40, array_sum(array_column($analytics['secondary'], 'value')));
        $this->assertStringContainsString('per kamar', $analytics['lineTitle']);
    }
}
