<?php

namespace Tests\Feature;

use App\CageStatus;
use App\Filament\Widgets\OutboundOverviewStatsWidget;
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

class OutboundOverviewStatsWidgetTest extends TestCase
{
    use RefreshDatabase;

    protected function makeCage(array $overrides = []): Cage
    {
        $customer = $overrides['customer'] ?? Customer::create(['kode' => 'C'.rand(100000, 999999), 'nama' => 'PT Uji']);
        $product = $overrides['product'] ?? Product::create(['customer_id' => $customer->id, 'kode' => 'SKU1', 'deskripsi' => 'Produk Uji', 'uom' => 'dus']);
        $pallet = PalletType::create(['nama' => 'Palet '.rand(100000, 999999), 'tare_kg' => 20]);
        $order = $overrides['inboundOrder'] ?? InboundOrder::create(['customer_id' => $customer->id, 'tanggal' => now()]);

        unset($overrides['customer'], $overrides['product'], $overrides['inboundOrder']);

        $defaults = [
            'cage_id' => 'CG-'.rand(1000000, 9999999),
            'barcode' => 'CG-'.rand(1000000, 9999999),
            'inbound_id' => $order->id,
            'product_id' => $product->id,
            'customer_id' => $customer->id,
            'jumlah_dus_awal' => 10,
            'jumlah_dus_sisa' => 10,
            'pallet_type_id' => $pallet->id,
            'gross_kg' => 120,
            'tare_kg' => 20,
            'net_kg' => 100,
            'lot_no' => 'LOT1',
            'status' => CageStatus::STORED,
            'stock_status' => 'Normal',
            'tgl_masuk' => now()->toDateString(),
        ];

        return Cage::create(array_merge($defaults, $overrides));
    }

    public function test_computes_today_counts_and_seven_day_trends(): void
    {
        $this->actingAs(User::factory()->create());

        $customer = Customer::create(['kode' => 'CUST1', 'nama' => 'PT Uji']);
        $cage = $this->makeCage(['customer' => $customer]);
        $order = OutboundOrder::create(['customer_id' => $customer->id, 'tanggal' => now()]);
        $line = OutboundLine::create(['outbound_id' => $order->id, 'product_id' => $cage->product_id, 'qty_diminta' => 10, 'uom' => 'dus']);

        OutboundOrder::create(['customer_id' => $customer->id, 'tanggal' => now()]);

        // Hari ini: 1 pick selesai (picked_at hari ini), 1 pick pending.
        Pick::create(['outbound_id' => $order->id, 'outbound_line_id' => $line->id, 'cage_id' => $cage->id, 'dus_rencana' => 5, 'picked_at' => now(), 'net_kg_keluar' => 50]);
        Pick::create(['outbound_id' => $order->id, 'outbound_line_id' => $line->id, 'cage_id' => $cage->id, 'dus_rencana' => 3, 'picked_at' => null]);

        // Kemarin: 1 pick selesai -- masuk trend, bukan hitungan hari ini.
        Pick::create(['outbound_id' => $order->id, 'outbound_line_id' => $line->id, 'cage_id' => $cage->id, 'dus_rencana' => 2, 'picked_at' => now()->subDay(), 'net_kg_keluar' => 20]);

        $stats = Livewire::test(OutboundOverviewStatsWidget::class)->instance()->computeStats();

        $this->assertSame(2, $stats['outbound_order_hari_ini']);
        $this->assertSame(1, $stats['picks_pending']);
        $this->assertSame(2, $stats['picks_completed']);
        $this->assertSame(50.0, $stats['berat_keluar_hari_ini']);

        $this->assertCount(7, $stats['outbound_order_trend']);
        $this->assertSame(2, end($stats['outbound_order_trend']));
        $this->assertCount(7, $stats['picks_completed_trend']);
        $this->assertSame(1, end($stats['picks_completed_trend']));
    }

    public function test_hidden_from_roles_without_back_office_access(): void
    {
        $this->actingAs(User::factory()->gateSecurity()->create());

        $this->assertFalse(OutboundOverviewStatsWidget::canView());
    }
}
