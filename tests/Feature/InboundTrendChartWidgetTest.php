<?php

namespace Tests\Feature;

use App\Filament\Widgets\InboundTrendChartWidget;
use App\Models\Cage;
use App\Models\Customer;
use App\Models\InboundOrder;
use App\Models\PalletType;
use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class InboundTrendChartWidgetTest extends TestCase
{
    use RefreshDatabase;

    protected function makeCage(Customer $customer, Product $product, InboundOrder $order): Cage
    {
        $pallet = PalletType::create(['nama' => 'Palet '.rand(100000, 999999), 'tare_kg' => 20]);

        return Cage::create([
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
            'status' => 'PENDING',
            'stock_status' => 'Normal',
            'tgl_masuk' => now()->toDateString(),
        ]);
    }

    public function test_computes_order_and_cage_counts_per_bucket_within_period(): void
    {
        $this->actingAs(User::factory()->create());

        $customer = Customer::create(['kode' => 'CUST1', 'nama' => 'PT Uji']);
        $product = Product::create(['customer_id' => $customer->id, 'kode' => 'SKU1', 'deskripsi' => 'Produk Uji', 'uom' => 'dus']);

        $orderToday = InboundOrder::create(['customer_id' => $customer->id, 'tanggal' => now()]);
        $this->makeCage($customer, $product, $orderToday);
        $this->makeCage($customer, $product, $orderToday);

        // Lebih dari 30 hari lalu -- di luar periode '30d', tidak boleh masuk.
        InboundOrder::create(['customer_id' => $customer->id, 'tanggal' => now()->subDays(45)]);

        $series = Livewire::test(InboundTrendChartWidget::class, ['filters' => ['period' => '30d']])
            ->instance()->computeSeries();

        $this->assertCount(30, $series['labels']);
        $this->assertCount(30, $series['orders']);
        $this->assertCount(30, $series['cages']);
        $this->assertSame(1, end($series['orders']));
        $this->assertSame(2, end($series['cages']));
        // Order 45 hari lalu di luar jendela '30d' -- total order dalam
        // periode cuma 1 (yang hari ini), bukan 2.
        $this->assertSame(1, array_sum($series['orders']));
    }

    public function test_hidden_from_roles_without_back_office_access(): void
    {
        $this->actingAs(User::factory()->forkliftDriver()->create());

        $this->assertFalse(InboundTrendChartWidget::canView());
    }
}
