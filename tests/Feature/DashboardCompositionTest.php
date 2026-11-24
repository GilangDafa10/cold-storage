<?php

namespace Tests\Feature;

use App\CageStatus;
use App\Filament\Widgets\GoodsFlowChartWidget;
use App\Filament\Widgets\WarehouseActivityChartWidget;
use App\Filament\Widgets\WarehouseSummaryWidget;
use App\Models\Cage;
use App\Models\Customer;
use App\Models\InboundOrder;
use App\Models\Invoice;
use App\Models\Location;
use App\Models\OutboundLine;
use App\Models\OutboundOrder;
use App\Models\PalletType;
use App\Models\Pick;
use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class DashboardCompositionTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-10-20 14:00:00');
        $this->actingAs(User::factory()->supervisor()->create());
    }

    protected function cage(array $attributes = []): Cage
    {
        $customer = Customer::firstOrCreate(['kode' => 'TEST'], ['nama' => 'PT Uji']);
        $product = Product::firstOrCreate(['customer_id' => $customer->id, 'kode' => 'SKU'], ['deskripsi' => 'Produk', 'uom' => 'dus']);
        $pallet = PalletType::firstOrCreate(['nama' => 'Uji'], ['tare_kg' => 20]);
        $inbound = InboundOrder::create(['customer_id' => $customer->id, 'tanggal' => $attributes['tgl_masuk'] ?? today()]);

        return Cage::create(array_merge([
            'cage_id' => 'CG-'.random_int(1000000, 9999999), 'barcode' => 'CG-'.random_int(1000000, 9999999),
            'inbound_id' => $inbound->id, 'product_id' => $product->id, 'customer_id' => $customer->id,
            'pallet_type_id' => $pallet->id, 'jumlah_dus_awal' => 10, 'jumlah_dus_sisa' => 10,
            'gross_kg' => 120, 'tare_kg' => 20, 'net_kg' => 100, 'lot_no' => 'LOT',
            'status' => CageStatus::STORED, 'stock_status' => 'Normal', 'tgl_masuk' => today(),
        ], $attributes));
    }

    public function test_activity_combines_orders_cages_and_confirmed_picks_and_obeys_period(): void
    {
        $cage = $this->cage(['tgl_masuk' => today()->subDay()]);
        $this->cage(['status' => CageStatus::PENDING]);
        $order = OutboundOrder::create(['customer_id' => $cage->customer_id, 'tanggal' => today()]);
        $line = OutboundLine::create(['outbound_id' => $order->id, 'product_id' => $cage->product_id, 'qty_diminta' => 10, 'uom' => 'dus']);
        Pick::create(['outbound_id' => $order->id, 'outbound_line_id' => $line->id, 'cage_id' => $cage->id, 'dus_rencana' => 5, 'picked_at' => now(), 'gateout_at' => now(), 'net_kg_keluar' => 25]);
        Pick::create(['outbound_id' => $order->id, 'outbound_line_id' => $line->id, 'cage_id' => $cage->id, 'dus_rencana' => 5, 'picked_at' => null]);

        $widget = Livewire::test(WarehouseActivityChartWidget::class, ['filters' => ['period' => 'today']]);
        $today = $widget->instance()->computeSeries();
        $this->assertSame([1], $today['inbound']);
        $this->assertSame([1], $today['outbound']);
        $this->assertSame([1], $today['cages']);
        $this->assertSame([1], $today['picks']);
        $this->assertSame([1], $today['waiting']);
        $this->assertSame([0], $today['placed']);

        $widget = Livewire::test(WarehouseActivityChartWidget::class, ['filters' => ['period' => '7d']]);
        $week = $widget->instance()->computeSeries();
        $this->assertCount(7, $week['labels']);
        $this->assertSame(2, array_sum($week['cages']));
        $this->assertSame(1, array_sum($week['picks']));
        $this->assertSame(1, array_sum($week['placed']));
        $data = (fn () => $this->getData())->call($widget->instance());
        $this->assertSame(['bar', 'bar', 'line', 'line'], array_column($data['datasets'], 'type'));
        $this->assertSame($week['waiting'], $data['datasets'][0]['putawayWaiting']);
    }

    public function test_weight_difference_can_be_negative_and_does_not_mean_stock_balance(): void
    {
        $cage = $this->cage(['tgl_masuk' => today()->subDay()]);
        $order = OutboundOrder::create(['customer_id' => $cage->customer_id, 'tanggal' => today()]);
        $line = OutboundLine::create(['outbound_id' => $order->id, 'product_id' => $cage->product_id, 'qty_diminta' => 5, 'uom' => 'dus']);
        Pick::create(['outbound_id' => $order->id, 'outbound_line_id' => $line->id, 'cage_id' => $cage->id, 'dus_rencana' => 5, 'net_kg_keluar' => 25, 'picked_at' => now(), 'gateout_at' => now()]);
        $widget = Livewire::test(GoodsFlowChartWidget::class, ['filters' => ['period' => 'today']])->instance();
        $data = (fn () => $this->getData())->call($widget);
        $this->assertSame('line', $data['datasets'][0]['type']);
        $this->assertSame([-25.0], $data['datasets'][0]['data']);
        $this->assertStringContainsString('bukan saldo stok', $widget->getDescription());
    }

    public function test_capacity_includes_every_active_floor_cell_and_invoice_counts_are_snapshots(): void
    {
        $bounded = Location::create(['kode' => 'A-01-01', 'chamber' => 'A', 'kapasitas' => 2]);
        $formerlyUnbounded = Location::create(['kode' => 'A-01-02', 'chamber' => 'A', 'kapasitas' => null]);
        $blocked = Location::create(['kode' => 'A-01-03', 'chamber' => 'A', 'kapasitas' => 10, 'status' => 'blocked']);
        foreach ([$bounded, $formerlyUnbounded, $blocked] as $location) {
            $this->cage(['location_id' => $location->id]);
        }
        foreach (['draft', 'terbit', 'lunas'] as $status) {
            Invoice::create(['customer_id' => Customer::first()->id, 'metode' => 'Storage - Pallet', 'periode_awal' => today()->subMonths(2), 'periode_akhir' => today()->subMonth(), 'subtotal' => 100000, 'ppn' => 0, 'total' => 100000, 'status' => $status]);
        }
        $summary = Livewire::test(WarehouseSummaryWidget::class)->instance()->computeSummary();
        $this->assertSame(16, $summary['capacity']);
        $this->assertSame(2, $summary['used']);
        $this->assertSame(14, $summary['available']);
        $this->assertSame(12.5, $summary['occupancy']['persen']);
        $this->assertSame(2, $summary['occupancy']['total']);
        $this->assertSame(['draft' => 1, 'terbit' => 1, 'lunas' => 1], $summary['invoices']);
        $this->assertSame(3, $summary['invoiceTotal']);
    }

    public function test_summary_handles_empty_data_and_back_office_authorization(): void
    {
        $widget = Livewire::test(WarehouseSummaryWidget::class)->assertSee('Belum ada invoice.');
        $data = $widget->instance()->computeSummary();
        $this->assertSame(0, $data['capacity']);
        $this->assertSame(0, $data['invoiceTotal']);
        foreach ([User::factory()->forkliftDriver()->create(), User::factory()->gateSecurity()->create()] as $user) {
            $this->actingAs($user);
            $this->assertFalse(WarehouseActivityChartWidget::canView());
            $this->assertFalse(WarehouseSummaryWidget::canView());
        }
    }
}
