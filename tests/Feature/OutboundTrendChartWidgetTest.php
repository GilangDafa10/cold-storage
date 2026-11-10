<?php

namespace Tests\Feature;

use App\Filament\Widgets\OutboundTrendChartWidget;
use App\Models\Cage;
use App\Models\Customer;
use App\Models\InboundOrder;
use App\Models\OutboundLine;
use App\Models\OutboundOrder;
use App\Models\PalletType;
use App\Models\Pick;
use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class OutboundTrendChartWidgetTest extends TestCase
{
    use RefreshDatabase;

    public function test_computes_order_and_completed_pick_counts_per_bucket_within_period(): void
    {
        $this->actingAs(User::factory()->create());

        $customer = Customer::create(['kode' => 'CUST1', 'nama' => 'PT Uji']);
        $product = Product::create(['customer_id' => $customer->id, 'kode' => 'SKU1', 'deskripsi' => 'Produk Uji', 'uom' => 'dus']);
        $pallet = PalletType::create(['nama' => 'Palet Uji', 'tare_kg' => 20]);
        $inboundOrder = InboundOrder::create(['customer_id' => $customer->id, 'tanggal' => now()]);
        $cage = Cage::create([
            'cage_id' => 'CG-1', 'barcode' => 'CG-1', 'inbound_id' => $inboundOrder->id,
            'product_id' => $product->id, 'customer_id' => $customer->id,
            'jumlah_dus_awal' => 10, 'jumlah_dus_sisa' => 10, 'pallet_type_id' => $pallet->id,
            'gross_kg' => 120, 'tare_kg' => 20, 'net_kg' => 100, 'lot_no' => 'LOT1',
            'status' => 'STORED', 'stock_status' => 'Normal', 'tgl_masuk' => now()->toDateString(),
        ]);

        $orderToday = OutboundOrder::create(['customer_id' => $customer->id, 'tanggal' => now()]);
        $line = OutboundLine::create(['outbound_id' => $orderToday->id, 'product_id' => $product->id, 'qty_diminta' => 5, 'uom' => 'dus']);

        // 1 pick selesai hari ini, 1 masih pending (tidak boleh ikut kehitung).
        Pick::create(['outbound_id' => $orderToday->id, 'outbound_line_id' => $line->id, 'cage_id' => $cage->id, 'dus_rencana' => 5, 'picked_at' => now(), 'gateout_at' => now()]);
        Pick::create(['outbound_id' => $orderToday->id, 'outbound_line_id' => $line->id, 'cage_id' => $cage->id, 'dus_rencana' => 3, 'picked_at' => null]);

        $series = Livewire::test(OutboundTrendChartWidget::class, ['filters' => ['period' => 'today']])
            ->instance()->computeSeries();

        $this->assertCount(1, $series['labels']);
        $this->assertSame(1, $series['orders'][0]);
        $this->assertSame(1, $series['picks'][0]);
    }

    public function test_hidden_from_roles_without_back_office_access(): void
    {
        $this->actingAs(User::factory()->gateSecurity()->create());

        $this->assertFalse(OutboundTrendChartWidget::canView());
    }
}
