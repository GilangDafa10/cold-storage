<?php

namespace Tests\Feature;

use App\CageStatus;
use App\Filament\Widgets\PutawayOverviewStatsWidget;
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

class PutawayOverviewStatsWidgetTest extends TestCase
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
            'status' => CageStatus::PENDING,
            'stock_status' => 'Normal',
            'tgl_masuk' => now()->toDateString(),
        ];

        return Cage::create(array_merge($defaults, $overrides));
    }

    public function test_computes_cage_counts_and_location_occupancy(): void
    {
        $this->actingAs(User::factory()->create());

        $this->makeCage(['status' => CageStatus::PENDING]);
        $this->makeCage(['status' => CageStatus::PENDING]);
        $this->makeCage(['status' => CageStatus::STORED]);

        $full = Location::create(['kode' => 'A-01-1', 'chamber' => 'A', 'baris' => '01', 'level' => '1', 'kapasitas' => 1]);
        $empty = Location::create(['kode' => 'A-02-1', 'chamber' => 'A', 'baris' => '02', 'level' => '1', 'kapasitas' => 10]);

        $storedCage = $this->makeCage(['status' => CageStatus::STORED]);
        $storedCage->update(['location_id' => $full->id]);

        $stats = Livewire::test(PutawayOverviewStatsWidget::class)->instance()->computeStats();

        $this->assertSame(2, $stats['cages_pending_putaway']);
        $this->assertSame(2, $stats['cages_stored']);
        $this->assertSame(1, $stats['empty_locations']);
        $this->assertSame(1, $stats['full_locations']);
        $this->assertGreaterThan(0, $stats['occupancy_percentage']);
    }

    public function test_hidden_from_roles_without_back_office_access(): void
    {
        $this->actingAs(User::factory()->gateSecurity()->create());

        $this->assertFalse(PutawayOverviewStatsWidget::canView());
    }
}
