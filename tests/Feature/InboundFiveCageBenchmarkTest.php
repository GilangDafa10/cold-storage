<?php

namespace Tests\Feature;

use App\Filament\Pages\InboundWork;
use App\Models\Cage;
use App\Models\CageAsset;
use App\Models\Customer;
use App\Models\InboundOrder;
use App\Models\Location;
use App\Models\PalletType;
use App\Models\PricingType;
use App\Models\Product;
use App\Models\RateCard;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/** Application timing only: physical handling, browser/printer and WiFi require warehouse acceptance. */
class InboundFiveCageBenchmarkTest extends TestCase
{
    use RefreshDatabase;

    public function test_five_consecutive_cages_retain_truck_data_and_request_a_label_each_time(): void
    {
        $this->withoutVite();
        $this->actingAs(User::factory()->admin()->create());
        $customer = Customer::create(['kode' => 'SPEED', 'nama' => 'PT Uji Kecepatan']);
        $product = Product::create(['customer_id' => $customer->id, 'kode' => 'SPEED-SKU', 'deskripsi' => 'Barang Uji', 'uom' => 'dus']);
        $pallet = PalletType::create(['nama' => 'Palet Uji Cepat', 'tare_kg' => 20]);
        $location = Location::create(['kode' => '1-01-01', 'chamber' => '1', 'baris' => '01', 'kolom' => 1, 'kapasitas' => 10, 'status' => 'normal']);
        $type = PricingType::where('nama', 'Storage - Pallet')->value('id');
        RateCard::create(['customer_id' => $customer->id, 'pricing_type_id' => $type, 'tarif' => 150000, 'minimum' => 0]);
        for ($i = 1; $i <= 5; $i++) {
            CageAsset::create(['kode' => 'S-'.$i, 'barcode' => 'S-'.$i, 'pallet_type_id' => $pallet->id]);
        }
        $page = Livewire::test(InboundWork::class)->fillForm(['customer_id' => $customer->id, 'product_id' => $product->id,
            'pricing_type_id' => $type, 'truck_plate' => 'B 5555 XY', 'supplier' => 'Supplier Uji', 'plugin_jam' => 2, 'overtime_jam' => 1]);
        $times = [];
        for ($i = 1; $i <= 5; $i++) {
            $started = hrtime(true);
            $page->fillForm(['cage_asset_kode' => 'S-'.$i, 'gross_kg' => 120 + $i, 'tare_kg' => 20, 'jumlah_dus' => 10,
                'planned_location_id' => $location->id])->call('save')->assertHasNoFormErrors()
                ->assertDispatched('inbound-label-requested')->assertDispatched('inbound-focus-cage')
                ->assertSet('data.truck_plate', 'B 5555 XY')->assertSet('data.product_id', $product->id);
            $times[] = round((hrtime(true) - $started) / 1e6, 2);
            $this->assertDatabaseCount('cages', $i);
            $this->assertDatabaseCount('inbound_orders', 1);
            $this->assertNull($page->get('data')['cage_asset_kode'] ?? null);
        }
        $order = InboundOrder::sole();
        $this->assertEquals(2, $order->plugin_jam);
        $this->assertEquals(1, $order->overtime_jam);
        $this->assertSame(5, Cage::where('inbound_id', $order->id)->count());
        $this->assertDatabaseCount('stock_movements', 5);
        $result = ['scope' => 'Livewire application on isolated SQLite; excludes browser/network/physical printer', 'per_cage_ms' => $times,
            'average_ms' => round(array_sum($times) / 5, 2), 'maximum_ms' => max($times), 'total_ms' => round(array_sum($times), 2)];
        if ($path = getenv('KENT_INBOUND_BENCHMARK_PATH')) {
            file_put_contents($path, json_encode($result, JSON_PRETTY_PRINT).PHP_EOL);
        }
    }
}
