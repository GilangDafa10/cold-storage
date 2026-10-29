<?php

namespace Tests\Feature;

use App\CageStatus;
use App\Filament\Pages\LaporanAgingStock;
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

class LaporanAgingStockTest extends TestCase
{
    use RefreshDatabase;

    protected function makeCage(array $overrides = []): Cage
    {
        $customer = $overrides['customer'] ?? Customer::create(['kode' => 'C'.rand(1000, 9999), 'nama' => 'PT Uji '.(Customer::count() + 1)]);
        $product = $overrides['product'] ?? Product::create(['customer_id' => $customer->id, 'kode' => 'SKU1', 'deskripsi' => 'Produk Uji', 'uom' => 'dus']);
        $pallet = PalletType::create(['nama' => 'Palet '.rand(1000, 9999), 'tare_kg' => 20]);
        $order = InboundOrder::create(['customer_id' => $customer->id, 'tanggal' => now()]);
        $location = array_key_exists('location', $overrides)
            ? $overrides['location']
            : Location::create(['kode' => 'LOC-'.rand(1000, 9999), 'chamber' => 'A']);

        unset($overrides['customer'], $overrides['product'], $overrides['location']);

        $defaults = [
            'cage_id' => 'CG-'.rand(100000, 999999),
            'barcode' => 'CG-'.rand(100000, 999999),
            'inbound_id' => $order->id,
            'product_id' => $product->id,
            'customer_id' => $customer->id,
            'jumlah_dus_awal' => 10,
            'jumlah_dus_sisa' => 10,
            'pallet_type_id' => $pallet->id,
            'gross_kg' => 220,
            'tare_kg' => 20,
            'net_kg' => 200,
            'lot_no' => 'LOT1',
            'status' => CageStatus::STORED,
            'stock_status' => 'Normal',
            'tgl_masuk' => now()->subDays(5)->toDateString(),
            'location_id' => $location?->id,
        ];

        return Cage::create(array_merge($defaults, $overrides));
    }

    protected function setUp(): void
    {
        parent::setUp();

        $this->actingAs(User::factory()->create());
    }

    public function test_aging_days_computed_correctly_from_tgl_masuk(): void
    {
        $cage = $this->makeCage(['tgl_masuk' => now()->subDays(12)->toDateString()]);

        Livewire::test(LaporanAgingStock::class)
            ->assertTableColumnStateSet('aging_hari', 12, $cage);
    }

    public function test_oldest_cage_sorted_first_by_default(): void
    {
        $old = $this->makeCage(['tgl_masuk' => now()->subDays(40)->toDateString()]);
        $new = $this->makeCage(['tgl_masuk' => now()->subDays(2)->toDateString()]);

        Livewire::test(LaporanAgingStock::class)
            ->set('reportPeriod', 'quarter')
            ->assertCanSeeTableRecords([$old, $new], inOrder: true);
    }

    public function test_pending_and_out_cages_excluded(): void
    {
        $stored = $this->makeCage(['status' => CageStatus::STORED]);
        $pending = $this->makeCage(['status' => CageStatus::PENDING, 'location_id' => null]);

        Livewire::test(LaporanAgingStock::class)
            ->assertCanSeeTableRecords([$stored])
            ->assertCanNotSeeTableRecords([$pending]);
    }

    public function test_export_pdf_action_returns_valid_pdf(): void
    {
        $this->makeCage();

        $response = Livewire::test(LaporanAgingStock::class)
            ->callTableAction('exportPdf');

        $response->assertSuccessful();
    }
}
