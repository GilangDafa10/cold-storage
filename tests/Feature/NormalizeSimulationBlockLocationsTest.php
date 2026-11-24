<?php

namespace Tests\Feature;

use App\Filament\Pages\InboundWork;
use App\Models\Cage;
use App\Models\CageAsset;
use App\Models\Customer;
use App\Models\InboundOrder;
use App\Models\Location;
use App\Models\PalletType;
use App\Models\Product;
use App\Models\User;
use Database\Seeders\NormalizeSimulationBlockLocationsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use RuntimeException;
use Tests\TestCase;

class NormalizeSimulationBlockLocationsTest extends TestCase
{
    use RefreshDatabase;

    public function test_conversion_preserves_stock_ids_capacity_existing_blocks_and_is_idempotent(): void
    {
        $this->withoutVite();
        $this->actingAs(User::factory()->supervisor()->create());
        $existing = Location::create(['chamber' => '1', 'block' => 'A', 'lane' => 1, 'depth' => 1, 'kapasitas' => 3, 'status' => 'normal']);
        $old = Location::create(['kode' => '1-01-01', 'chamber' => '1', 'baris' => '01', 'kolom' => 1, 'kapasitas' => 12, 'status' => 'normal']);
        $alias = Location::create(['kode' => '1-01-02', 'legacy_kode' => 'A-L2', 'chamber' => '1', 'baris' => '01', 'kolom' => 2, 'location_type' => 'rack', 'kapasitas' => 3, 'status' => 'blocked']);
        $customer = Customer::create(['kode' => 'SIM', 'nama' => 'PT Simulasi']);
        $product = Product::create(['customer_id' => $customer->id, 'kode' => 'SIM', 'deskripsi' => 'Barang simulasi', 'uom' => 'kg']);
        $pallet = PalletType::create(['nama' => 'Simulasi', 'tare_kg' => 10]);
        $order = InboundOrder::create(['no' => 'SIM-IN', 'customer_id' => $customer->id, 'tanggal' => today(), 'status' => 'draft']);
        $asset = CageAsset::create(['kode' => 'S-0001', 'barcode' => 'S-0001', 'pallet_type_id' => $pallet->id]);
        $cage = Cage::create(['cage_asset_id' => $asset->id, 'customer_id' => $customer->id, 'product_id' => $product->id,
            'inbound_id' => $order->id, 'pallet_type_id' => $pallet->id, 'gross_kg' => 110, 'tare_kg' => 10, 'net_kg' => 100,
            'location_id' => $old->id, 'planned_location_id' => $old->id, 'planned_location_code' => $old->kode,
            'status' => 'STORED', 'tgl_masuk' => today(), 'stack_position' => 1, 'lot_no' => 'SIM-LOT']);
        $beforeCage = $cage->fresh()->getRawOriginal();
        $beforeExisting = $existing->fresh()->getRawOriginal();
        app(NormalizeSimulationBlockLocationsSeeder::class)->run();
        $this->assertSame('1-B01', $old->fresh()->kode);
        $this->assertSame('1-B03', $alias->fresh()->kode);
        $this->assertSame(8, $old->fresh()->kapasitas);
        $this->assertSame('floor', $alias->fresh()->location_type);
        $this->assertSame(8, $alias->fresh()->kapasitas);
        $this->assertSame('blocked', $alias->fresh()->status);
        $this->assertSame($old->id, Location::findByBarcode('1-01-01')->id);
        $this->assertSame($alias->id, Location::findByBarcode('A-L2')->id);
        $this->assertSame($beforeExisting, $existing->fresh()->getRawOriginal());
        $expectedCage = array_replace($beforeCage, ['planned_location_code' => '1-B01', 'label_revision' => $beforeCage['label_revision'] + 1]);
        $this->assertEquals($expectedCage, $cage->fresh()->getRawOriginal());
        $this->assertSame(3, Location::accessibleFromAisle()->count());
        $this->assertSame(0, Location::whereNull('block')->count());
        $this->assertDatabaseCount('stock_movements', 0);
        $snapshot = fn () => collect(['locations', 'cages', 'activity_logs'])->mapWithKeys(fn ($table) => [$table => DB::table($table)->orderBy('id')->get()->toJson()])->all();
        $after = $snapshot();
        app(NormalizeSimulationBlockLocationsSeeder::class)->run();
        $this->assertSame($after, $snapshot());
        Livewire::test(InboundWork::class)->assertDontSee('data-destination-format', false)
            ->assertDontSee('Lokasi lama')->assertDontSee('Denah baru')
            ->fillForm(['customer_id' => $customer->id, 'product_id' => $product->id])
            ->call('browseDestinationRoom', '1')->call('chooseLocation', $old->id)
            ->assertSet('data.planned_location_id', $old->id)->assertSee('1-B01');
    }

    public function test_collision_aborts_every_location_before_changes(): void
    {
        $old = Location::create(['kode' => '1-01-01', 'chamber' => '1', 'baris' => '01', 'kolom' => 1, 'kapasitas' => 3]);
        $collision = Location::create(['kode' => '2-01-01', 'legacy_kode' => '1-A01', 'chamber' => '2', 'baris' => '01', 'kolom' => 1]);
        $before = Location::orderBy('id')->get()->toJson();
        try {
            app(NormalizeSimulationBlockLocationsSeeder::class)->run();
            $this->fail('Barcode collision should abort the batch');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('1-A01', $e->getMessage());
            $this->assertSame($before, Location::orderBy('id')->get()->toJson());
            $this->assertDatabaseCount('activity_logs', 0);
        }
    }
}
