<?php

namespace Tests\Feature;

use App\CageStatus;
use App\Filament\Pages\RoomMap;
use App\Models\Cage;
use App\Models\CageAsset;
use App\Models\Customer;
use App\Models\InboundOrder;
use App\Models\Location;
use App\Models\PalletType;
use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class BlockRoomMapTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->actingAs(User::factory()->supervisor()->create());
    }

    private function location(int $depth): Location
    {
        return Location::create(['chamber' => '5', 'block' => 'B', 'lane' => 9, 'depth' => $depth,
            'kapasitas' => 2, 'location_type' => 'floor', 'status' => 'normal']);
    }

    private function cage(Location $location): Cage
    {
        $customer = Customer::create(['kode' => 'MAP', 'nama' => 'Customer Peta']);
        $product = Product::create(['customer_id' => $customer->id, 'kode' => 'MAP-SKU', 'deskripsi' => 'Barang Peta', 'uom' => 'dus']);
        $pallet = PalletType::create(['nama' => 'Cage Besi', 'tare_kg' => 20]);
        $asset = CageAsset::create(['kode' => 'M-0001', 'barcode' => 'M-0001', 'pallet_type_id' => $pallet->id]);
        $order = InboundOrder::create(['customer_id' => $customer->id, 'tanggal' => today()]);

        return Cage::create(['cage_asset_id' => $asset->id, 'customer_id' => $customer->id, 'product_id' => $product->id,
            'pallet_type_id' => $pallet->id, 'inbound_id' => $order->id, 'gross_kg' => 120, 'tare_kg' => 20, 'net_kg' => 100,
            'jumlah_dus_awal' => 10, 'jumlah_dus_sisa' => 10, 'location_id' => $location->id, 'stack_position' => 1,
            'lot_no' => 'MAP-LOT', 'tgl_masuk' => today(), 'status' => CageStatus::STORED, 'stock_status' => 'Normal']);
    }

    public function test_reference_map_loads_without_creating_locations_or_stock(): void
    {
        Livewire::test(RoomMap::class)->assertSee('Denah baru')->assertSee('Lokasi lama')
            ->assertSee('Belum terdaftar')->assertSee('Akses terhalang')
            ->assertSee('Denah utama')->assertSee('Area skematis');
        $this->assertDatabaseCount('locations', 0);
        $this->assertDatabaseCount('cages', 0);
        $this->assertDatabaseCount('stock_movements', 0);
    }

    public function test_map_exposes_side_access_separately_from_stock_status_and_refreshes_when_front_is_empty(): void
    {
        $front = $this->location(1);
        $back = $this->location(2);
        $cage = $this->cage($front);
        $data = collect(Livewire::test(RoomMap::class)->get('mapData'));
        $rear = $data->firstWhere('id', $back->id);
        $this->assertSame(18, $rear['position_number']);
        $this->assertSame('B', $rear['row']);
        $this->assertFalse($rear['side_accessible']);
        $this->assertSame(['5-B17'], $rear['side_blockers']);
        $this->assertStringContainsString('5-B17', $rear['access_message']);
        $this->assertSame('empty', $rear['tone']);
        $this->assertTrue($data->firstWhere('id', $front->id)['side_accessible']);
        $this->assertSame($cage->id, $data->firstWhere('id', $front->id)['cages'][0]['id']);
        $cage->update(['location_id' => null, 'stack_position' => null, 'in_transit_at' => now()]);
        $fresh = collect(Livewire::test(RoomMap::class)->get('mapData'))->firstWhere('id', $back->id);
        $this->assertTrue($fresh['side_accessible']);
        $this->assertNull($fresh['access_message']);
        $this->assertSame([], $fresh['side_blockers']);
        $this->assertSame('100.00', $cage->fresh()->net_kg);
        $this->assertDatabaseCount('stock_movements', 0);
    }

    public function test_missing_front_master_record_is_not_rendered_as_known_empty_access(): void
    {
        $back = $this->location(2);
        $rear = collect(Livewire::test(RoomMap::class)->get('mapData'))->firstWhere('id', $back->id);
        $this->assertFalse($rear['side_accessible']);
        $this->assertSame([], $rear['side_blockers']);
        $this->assertStringContainsString('belum terdaftar', $rear['access_message']);
        $this->assertDatabaseCount('locations', 1);
    }

    public function test_missing_stack_position_is_exposed_without_inventing_a_level(): void
    {
        $location = $this->location(1);
        $cage = $this->cage($location);
        $cage->update(['stack_position' => null]);
        $row = collect(Livewire::test(RoomMap::class)->get('mapData'))->firstWhere('id', $location->id);
        $this->assertSame(1, $row['count']);
        $this->assertSame([], $row['levels']);
        $this->assertNull($row['cages'][0]['level']);
        $this->assertSame($cage->id, $row['cages'][0]['id']);
        $this->assertNull($cage->fresh()->stack_position);
        $this->assertDatabaseCount('stock_movements', 0);
    }

    public function test_legacy_location_preserves_coordinates_and_does_not_gain_invented_block_data(): void
    {
        $location = Location::create(['kode' => '5-03-04', 'chamber' => '5', 'baris' => '03', 'kolom' => 4, 'kapasitas' => 3, 'status' => 'normal']);
        $data = collect(Livewire::test(RoomMap::class)->get('mapData'))->firstWhere('id', $location->id);
        $this->assertSame(3, $data['row']);
        $this->assertSame(4, $data['column']);
        $this->assertNull($data['block']);
        $this->assertNull($data['lane']);
        $this->assertNull($data['depth']);
        $this->assertNull($data['access_message']);
        $this->assertDatabaseCount('locations', 1);
    }
}
