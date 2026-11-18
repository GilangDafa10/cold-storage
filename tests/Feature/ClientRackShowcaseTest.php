<?php

namespace Tests\Feature;

use App\Filament\Pages\RoomMap;
use App\Models\Cage;
use App\Models\CageAsset;
use App\Models\Customer;
use App\Models\InboundOrder;
use App\Models\Location;
use App\Models\PalletType;
use App\Models\Product;
use App\Models\Setting;
use App\Models\StockMovement;
use App\Models\User;
use App\Services\FloorLocationService;
use Database\Seeders\ClientRackShowcaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use RuntimeException;
use Tests\TestCase;

class ClientRackShowcaseTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['app.rack_storage_enabled' => true]);
        User::factory()->supervisor()->create();
        Location::create(['chamber' => '3', 'baris' => '01', 'kolom' => 1, 'kode' => '3-01-01']);
        Setting::current()->update(['room_storage_rules' => [['chamber' => '3', 'categories' => ['meat'], 'halal_policy' => 'halal']]]);
    }

    public function test_sample_has_four_rack_slots_two_filled_two_empty_and_balanced_stock(): void
    {
        $this->seed(ClientRackShowcaseSeeder::class);
        $customer = Customer::sole();
        $this->assertSame('PT Contoh Pangan', $customer->nama);
        $this->assertSame('RUMP-20', Product::sole()->kode);
        $this->assertNull($customer->default_pricing_type_id);
        $this->assertSame('P', PalletType::sole()->asset_code_prefix);
        $slots = Location::whereIn('kode', ClientRackShowcaseSeeder::LOCATIONS)->withCount('occupyingCages')->get();
        $this->assertCount(4, $slots);
        $this->assertSame([1, 1, 0, 0], $slots->pluck('occupying_cages_count')->all());
        foreach ($slots as $slot) {
            $this->assertSame(1, $slot->kapasitas);
            $this->assertSame('500.00', $slot->max_weight_kg);
            $this->assertSame($customer->id, $slot->assigned_customer_id);
        }
        $this->assertEquals(400, Cage::sum('net_kg'));
        $this->assertEquals(400, StockMovement::where('tipe', 'IN')->sum('net_kg'));
        $this->assertSame(2, Cage::where('status', 'STORED')->where('stack_position', 1)->count());
        $this->assertSame('selesai', InboundOrder::sole()->status);
        $this->assertDatabaseCount('stock_movements', 2);
        $this->assertDatabaseCount('picks', 0);
        $this->assertDatabaseCount('rate_cards', 0);
        $this->assertDatabaseCount('invoices', 0);
        $this->assertSame(0, StockMovement::whereNotNull('user_id')->count());
    }

    public function test_existing_asset_and_settings_are_preserved_and_retry_does_not_reset_later_testing(): void
    {
        $oldType = PalletType::create(['nama' => 'Palet lama', 'asset_code_prefix' => 'P', 'tare_kg' => 20]);
        $oldAsset = CageAsset::create(['kode' => 'P00001', 'barcode' => 'P00001', 'pallet_type_id' => $oldType->id]);
        $before = $oldAsset->fresh()->getAttributes();
        $settings = Setting::current()->getAttributes();
        $this->seed(ClientRackShowcaseSeeder::class);
        $this->assertSame($before, $oldAsset->fresh()->getAttributes());
        $this->assertSame($settings, Setting::current()->getAttributes());
        $this->assertSame(['P00002', 'P00003'], CageAsset::whereKeyNot($oldAsset->id)->orderBy('id')->pluck('kode')->all());
        $cage = Cage::firstOrFail();
        $destination = Location::where('kode', '3-A02-1')->firstOrFail();
        app(FloorLocationService::class)->move($cage, $destination, User::firstOrFail(), 'Uji pindah sampel rak');
        $this->seed(ClientRackShowcaseSeeder::class);
        $this->assertSame($destination->id, $cage->fresh()->location_id);
        $this->assertDatabaseCount('cages', 2);
        $this->assertDatabaseCount('inbound_orders', 1);
        $this->assertDatabaseCount('stock_movements', 2);
    }

    public function test_code_conflict_stops_without_overwriting_or_partially_creating_masters(): void
    {
        $existing = Customer::create(['kode' => 'CUST-001', 'nama' => 'Customer yang sudah ada']);
        try {
            $this->seed(ClientRackShowcaseSeeder::class);
            $this->fail('Existing customer was overwritten');
        } catch (RuntimeException $error) {
            $this->assertStringContainsString('berbenturan', $error->getMessage());
        }
        $this->assertSame('Customer yang sudah ada', $existing->fresh()->nama);
        $this->assertDatabaseCount('customers', 1);
        $this->assertDatabaseCount('products', 0);
        $this->assertDatabaseCount('pallet_types', 0);
        $this->assertDatabaseCount('cage_assets', 0);
    }

    public function test_incompatible_room_rolls_back_the_entire_sample(): void
    {
        Setting::current()->update(['room_storage_rules' => [['chamber' => '3', 'categories' => [], 'halal_policy' => 'unclassified']]]);
        try {
            $this->seed(ClientRackShowcaseSeeder::class);
            $this->fail('Sample bypassed room zoning');
        } catch (ValidationException) {
            $this->assertDatabaseCount('customers', 0);
            $this->assertDatabaseCount('products', 0);
            $this->assertDatabaseCount('pallet_types', 0);
            $this->assertDatabaseCount('cage_assets', 0);
            $this->assertDatabaseCount('inbound_orders', 0);
            $this->assertDatabaseCount('cages', 0);
            $this->assertDatabaseCount('locations', 1);
        }
    }

    public function test_rack_map_preserves_slot_details_without_separate_schematic(): void
    {
        $this->withoutVite();
        $this->seed(ClientRackShowcaseSeeder::class);
        $this->actingAs(User::firstOrFail());
        $page = Livewire::test(RoomMap::class)->assertDontSee('Skema posisi rak')
            ->assertSee('data-rack-capacity', false)->assertSee('PT Contoh Pangan')->assertSee('RUMP-20')
            ->assertSee('<option value="block">Denah baru</option>', false)
            ->assertSee('<option value="legacy">Lokasi lama</option>', false)
            ->assertDontSee('<option value="rack">', false);
        $mapLocations = collect($page->instance()->mapData)->keyBy('code');
        foreach (ClientRackShowcaseSeeder::LOCATIONS as $code) {
            $slot = $mapLocations->get($code);
            $this->assertNotNull($slot);
            $this->assertSame('A', $slot['rack_code']);
            $this->assertGreaterThan(0, $slot['rack_column']);
            $this->assertGreaterThan(0, $slot['rack_level']);
            $this->assertSame(1, $slot['capacity']);
            $this->assertEquals(500, $slot['max_weight_kg']);
        }
        $this->assertSame(1, $mapLocations['3-A01-2']['count']);
        $this->assertSame(2, $mapLocations['3-A01-2']['rack_level']);
        $this->assertSame('RUMP-20', $mapLocations['3-A01-2']['cages'][0]['sku']);
        $this->assertSame(0, $mapLocations['3-A02-2']['count']);
        $levelTwo = Location::where('kode', '3-A01-2')->firstOrFail();
        $page->call('showLocation', $levelTwo->id)->assertSee('Level rak 2');
        $this->assertNull($levelTwo->baris);
        $this->assertSame(1, $levelTwo->occupyingCages()->count());
    }
}
