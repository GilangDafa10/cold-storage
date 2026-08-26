<?php

namespace Tests\Feature;

use App\Filament\Widgets\StockByCustomerWidget;
use App\Models\Cage;
use App\Models\Customer;
use App\Models\InboundOrder;
use App\Models\Location;
use App\Models\PalletType;
use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class StockByCustomerWidgetTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->actingAs(User::factory()->supervisor()->create());
    }

    protected function makeCage(Customer $customer, float $netKg, string $status = 'STORED'): Cage
    {
        $product = Product::create(['customer_id' => $customer->id, 'kode' => 'SKU'.rand(100000, 999999), 'deskripsi' => 'Produk Uji', 'uom' => 'dus']);
        $pallet = PalletType::create(['nama' => 'Palet '.rand(100000, 999999), 'tare_kg' => 20]);
        $order = InboundOrder::create(['customer_id' => $customer->id, 'tanggal' => now()]);
        $location = Location::create(['kode' => 'LOC-'.rand(100000, 999999), 'chamber' => 'A']);

        return Cage::create([
            'cage_id' => 'CG-'.rand(1000000, 9999999),
            'barcode' => 'CG-'.rand(1000000, 9999999),
            'inbound_id' => $order->id,
            'product_id' => $product->id,
            'customer_id' => $customer->id,
            'lot_no' => 'LOT-'.rand(100000, 999999),
            'jumlah_dus_awal' => 10,
            'jumlah_dus_sisa' => 10,
            'pallet_type_id' => $pallet->id,
            'gross_kg' => $netKg + 20,
            'tare_kg' => 20,
            'net_kg' => $netKg,
            'location_id' => $location->id,
            'status' => $status,
            'stock_status' => 'Normal',
            'tgl_masuk' => now(),
        ]);
    }

    public function test_sums_net_weight_per_customer_excluding_out_cages(): void
    {
        $customerA = Customer::create(['kode' => 'CUSTA', 'nama' => 'PT Customer A']);
        $customerB = Customer::create(['kode' => 'CUSTB', 'nama' => 'PT Customer B']);

        $this->makeCage($customerA, 100);
        $this->makeCage($customerA, 50, 'PARTIAL');
        $this->makeCage($customerA, 999, 'OUT'); // tidak boleh ikut kehitung

        $this->makeCage($customerB, 200);

        Livewire::test(StockByCustomerWidget::class)
            ->assertCanSeeTableRecords([$customerA, $customerB])
            ->assertSuccessful();

        $this->assertSame(2, $customerA->cages()->whereIn('status', ['STORED', 'PARTIAL', 'PICKED'])->count());
        $this->assertEqualsWithDelta(150.0, (float) $customerA->cages()->whereIn('status', ['STORED', 'PARTIAL', 'PICKED'])->sum('net_kg'), 0.01);
    }

    public function test_customer_with_only_out_cages_is_excluded(): void
    {
        $customer = Customer::create(['kode' => 'ALLOUT', 'nama' => 'PT Sudah Keluar Semua']);
        $this->makeCage($customer, 100, 'OUT');

        Livewire::test(StockByCustomerWidget::class)
            ->assertCanNotSeeTableRecords([$customer]);
    }
}
