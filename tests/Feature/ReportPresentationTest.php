<?php

namespace Tests\Feature;

use App\Filament\Pages\LaporanInbound;
use App\Filament\Pages\LaporanOkupansi;
use App\Models\Customer;
use App\Models\InboundOrder;
use App\Models\Location;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class ReportPresentationTest extends TestCase
{
    use RefreshDatabase;

    public function test_report_count_includes_other_pages_and_follows_search_and_filters(): void
    {
        $this->actingAs(User::factory()->supervisor()->create());
        $customer = Customer::create(['kode' => 'REPORT', 'nama' => 'Pelanggan Laporan']);
        for ($i = 0; $i < 30; $i++) {
            InboundOrder::create([
                'customer_id' => $customer->id,
                'tanggal' => today(),
                'status' => $i < 18 ? 'draft' : 'selesai',
                'supplier' => 'Supplier Uji',
            ]);
        }
        $page = Livewire::test(LaporanInbound::class)
            ->set('tableRecordsPerPage', 10)
            ->assertSeeHtml('data-testid="report-result-count">30</strong>')
            ->filterTable('status', 'draft')
            ->assertSeeHtml('data-testid="report-result-count">18</strong>');

        $order = InboundOrder::where('status', 'draft')->first();
        $page->searchTable($order->no)
            ->assertSeeHtml('data-testid="report-result-count">1</strong>')
            ->searchTable('TIDAK-ADA-ORDER')
            ->assertSeeHtml('data-testid="report-result-count">0</strong>')
            ->assertSee('Tidak ada data sesuai pilihan')
            ->set('reportPeriod', 'quarter')
            ->call('removeTableFilters')
            ->assertSet('tableSearch', '')
            ->assertSet('reportPeriod', 'quarter')
            ->assertSeeHtml('data-testid="report-result-count">30</strong>');
    }

    public function test_occupancy_summary_follows_search_and_filters(): void
    {
        $this->actingAs(User::factory()->supervisor()->create());
        Location::create(['kode' => 'AKTIF-A', 'chamber' => 'A', 'kapasitas' => 2, 'status' => 'normal']);
        Location::create(['kode' => 'AKTIF-B', 'chamber' => 'B', 'kapasitas' => 2, 'status' => 'normal']);
        Location::create(['kode' => 'BLOK-A', 'chamber' => 'A', 'kapasitas' => 2, 'status' => 'blocked']);

        $page = Livewire::test(LaporanOkupansi::class);
        $this->assertSame(2, $page->instance()->getOccupancySummary()['total']);
        $page->filterTable('chamber', 'A');
        $this->assertSame(1, $page->instance()->getOccupancySummary()['total']);
        $page->filterTable('status', 'blocked');
        $this->assertSame(0, $page->instance()->getOccupancySummary()['total']);
    }
}
