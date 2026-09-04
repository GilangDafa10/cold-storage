<?php

namespace Tests\Feature;

use App\CageStatus;
use App\Filament\Widgets\PutawayInflowChartWidget;
use App\Models\Cage;
use App\Models\Customer;
use App\Models\InboundOrder;
use App\Models\PalletType;
use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class PutawayInflowChartWidgetTest extends TestCase
{
    use RefreshDatabase;

    protected function makeCage(Customer $customer, Product $product, InboundOrder $order, string $status): Cage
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
            'status' => $status,
            'stock_status' => 'Normal',
            'tgl_masuk' => now()->toDateString(),
        ]);
    }

    public function test_splits_cages_arrived_today_by_current_putaway_status(): void
    {
        $this->actingAs(User::factory()->create());

        $customer = Customer::create(['kode' => 'CUST1', 'nama' => 'PT Uji']);
        $product = Product::create(['customer_id' => $customer->id, 'kode' => 'SKU1', 'deskripsi' => 'Produk Uji', 'uom' => 'dus']);
        $order = InboundOrder::create(['customer_id' => $customer->id, 'tanggal' => now()]);

        $this->makeCage($customer, $product, $order, CageStatus::PENDING->value);
        $this->makeCage($customer, $product, $order, CageStatus::PENDING->value);
        $this->makeCage($customer, $product, $order, CageStatus::STORED->value);

        $series = Livewire::test(PutawayInflowChartWidget::class, ['filters' => ['period' => 'today']])
            ->instance()->computeSeries();

        $this->assertSame(2, $series['menunggu'][0]);
        $this->assertSame(1, $series['sudahPutaway'][0]);
    }

    public function test_hidden_from_roles_without_back_office_access(): void
    {
        $this->actingAs(User::factory()->forkliftDriver()->create());

        $this->assertFalse(PutawayInflowChartWidget::canView());
    }
}
