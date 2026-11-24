<?php

namespace Tests\Feature;

use App\CageStatus;
use App\Filament\Pages\ScanPutaway;
use App\Filament\Resources\LocationResource\Pages\CreateLocation;
use App\Filament\Resources\LocationResource\Pages\EditLocation;
use App\Filament\Resources\LocationResource\Pages\ListLocations;
use App\Models\ActivityLog;
use App\Models\Cage;
use App\Models\CageAsset;
use App\Models\Customer;
use App\Models\InboundOrder;
use App\Models\Location;
use App\Models\PalletType;
use App\Models\Product;
use App\Models\User;
use App\Services\FloorLocationService;
use App\Services\InboundIntakeService;
use App\Services\LocationBatchGenerator;
use App\Services\LocationSuggestionService;
use App\Services\PdaPutawayService;
use App\Services\StackAccessibilityService;
use Filament\Tables\Actions\EditAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\TestCase;

class RackLocationConfigurationTest extends TestCase
{
    use RefreshDatabase;

    private User $supervisor;

    private int $sequence = 0;

    protected function setUp(): void
    {
        parent::setUp();
        config(['app.rack_storage_enabled' => true]);
        $this->withoutVite();
        $this->actingAs($this->supervisor = User::factory()->supervisor()->create());
    }

    private function rack(array $extra = []): Location
    {
        return Location::create(array_merge(['chamber' => '3', 'rack_code' => 'A', 'rack_column' => 5,
            'rack_level' => 2, 'location_type' => 'rack', 'kapasitas' => 1, 'status' => 'blocked'], $extra));
    }

    public function test_deferring_racks_preserves_stored_stock_and_allows_moving_it_to_floor(): void
    {
        $rack = $this->rack(['status' => 'normal', 'max_weight_kg' => 200]);
        $cage = $this->cage();
        app(FloorLocationService::class)->place($cage->id, $rack->id, $this->supervisor);
        $before = $cage->fresh()->getRawOriginal();
        config(['app.rack_storage_enabled' => false]);
        $this->assertSame($before, $cage->fresh()->getRawOriginal());
        $this->assertFalse($rack->canReceive());
        $access = app(StackAccessibilityService::class);
        $this->assertTrue($access->isAccessible($cage->fresh(), $access->buildStacks(collect([$cage->fresh()]))));
        $floor = Location::create(['kode' => '1-01-01', 'chamber' => '1', 'baris' => '01', 'kolom' => 1, 'kapasitas' => 3, 'status' => 'normal']);
        app(FloorLocationService::class)->move($cage->fresh(), $floor, $this->supervisor, 'Pindahkan dari rak ke lantai');
        $this->assertSame($floor->id, $cage->fresh()->location_id);
        $this->assertSame('100.00', $cage->fresh()->net_kg);
        $this->assertDatabaseHas('locations', ['id' => $rack->id, 'status' => 'normal', 'location_type' => 'rack']);
        $incoming = $this->cage();
        try {
            app(FloorLocationService::class)->place($incoming->id, $rack->id, $this->supervisor);
            $this->fail('Deferred rack accepted a new placement');
        } catch (ValidationException $error) {
            $this->assertStringContainsString('Penyimpanan rak ditunda', $error->getMessage());
        }
        $this->assertNull($incoming->fresh()->location_id);
        $this->assertDatabaseCount('stock_movements', 0);
    }

    public function test_unprepared_online_rack_destination_is_replaced_with_floor_before_claiming(): void
    {
        $rack = $this->rack(['status' => 'normal', 'max_weight_kg' => 200]);
        $floor = Location::create(['kode' => '1-01-01', 'chamber' => '1', 'baris' => '01', 'kolom' => 1, 'status' => 'normal']);
        $cage = $this->cage(['planned_location_id' => $rack->id, 'planned_location_code' => $rack->kode]);
        config(['app.rack_storage_enabled' => false]);
        $this->withSession(['pda_device_id' => (string) Str::uuid()]);
        $this->actingAs(User::factory()->forkliftDriver()->create(['forklift_zone' => 'room']));
        Livewire::test(ScanPutaway::class)->call('selectCage', $cage->cage_id)
            ->assertSet('suggestedLocationId', $floor->id)->assertSet('scannedLocationId', $floor->id)
            ->call('savePutaway')->assertSet('status', 'success');
        $this->assertSame($floor->id, $cage->fresh()->location_id);
        $this->assertSame($floor->id, $cage->fresh()->planned_location_id);
        $this->assertSame(0, $rack->occupyingCages()->count());
    }

    public function test_prepared_offline_rack_task_can_sync_after_deferral_without_retargeting(): void
    {
        $rack = $this->rack(['status' => 'normal', 'max_weight_kg' => 200]);
        $cage = $this->cage(['planned_location_id' => $rack->id, 'planned_location_code' => $rack->kode]);
        $driver = User::factory()->forkliftDriver()->create(['forklift_zone' => 'room']);
        $service = app(PdaPutawayService::class);
        $device = (string) Str::uuid();
        $claim = $service->claim($cage, $driver, $device);
        config(['app.rack_storage_enabled' => false]);
        $this->assertSame($claim['claim_token'], $service->claim($cage->fresh(), $driver, $device)['claim_token']);
        $this->assertSame($rack->id, app(LocationSuggestionService::class)->suggest($cage->fresh())->id);
        $event = ['event_id' => (string) Str::uuid(), 'device_id' => $device, 'claim_token' => $claim['claim_token'],
            'location_id' => $rack->id, 'location_code' => $rack->kode, 'barcode' => $cage->barcode, 'occurred_at' => now()->toISOString()];
        $receipt = $service->synchronize($cage, $driver, $event);
        $this->assertSame($receipt, $service->synchronize($cage, $driver, $event));
        $this->assertSame($rack->id, $cage->fresh()->location_id);
        $this->assertSame(CageStatus::STORED, $cage->fresh()->status);
        $this->assertDatabaseCount('putaway_events', 1);
    }

    public function test_new_location_defaults_to_block_while_existing_legacy_geometry_stays_legacy(): void
    {
        Livewire::test(CreateLocation::class)->assertSet('data.layout_format', 'block');
        $legacy = Location::create(['chamber' => '1', 'kode' => '1-01-01', 'baris' => '01', 'kolom' => 1]);
        Livewire::test(EditLocation::class, ['record' => $legacy->id])->assertSet('data.layout_format', 'legacy');
    }

    public function test_batch_generation_supports_block_and_rack_without_overwriting_existing_slots(): void
    {
        $generator = app(LocationBatchGenerator::class);
        $this->assertSame(6, $generator->generateBlock('1', 'B', 1, 6, 3)['created']);
        $this->assertDatabaseHas('locations', ['kode' => '1-B04', 'lane' => 2, 'depth' => 2, 'kapasitas' => 3]);
        $this->assertSame(6, $generator->generateBlock('1', 'B', 1, 6, 10)['skipped']);
        $this->assertSame(3, Location::where('kode', '1-B04')->value('kapasitas'));
        $this->assertSame(4, $generator->generateRack('3', 'A', 2, 2)['created']);
        $rack = Location::where('kode', '3-A02-2')->firstOrFail();
        $this->assertSame('blocked', $rack->status);
        $this->assertNull($rack->max_weight_kg);
        $this->assertSame(1, $rack->kapasitas);
        $this->assertSame(4, $generator->generateRack('3', 'A', 2, 2, 500)['skipped']);
        $this->assertNull($rack->fresh()->max_weight_kg);
        $this->assertSame(2, $generator->generateRack('3', 'B', 1, 2, 500)['created']);
        $this->assertTrue(Location::where('kode', '3-B01-2')->firstOrFail()->canReceive());
        $this->assertDatabaseCount('cages', 0);
    }

    public function test_generate_dialog_creates_new_block_and_rack_coordinates(): void
    {
        Livewire::test(ListLocations::class)->callAction(['create', 'generateMassal'], data: [
            'format' => 'block', 'kamar' => '1', 'blok' => 'B', 'nomor_awal' => 1, 'nomor_akhir' => 4, 'kapasitas' => 3,
        ])->assertHasNoActionErrors();
        $this->assertSame(4, Location::where('block', 'B')->count());
        Livewire::test(ListLocations::class)->callAction(['create', 'generateMassal'], data: [
            'format' => 'rack', 'kamar' => '3', 'rak' => 'A', 'jumlah_kolom' => 2, 'jumlah_level' => 2, 'batas_beban' => null,
        ])->assertHasNoActionErrors();
        $this->assertSame(4, Location::where('location_type', 'rack')->where('status', 'blocked')->count());
    }

    private function cage(array $extra = []): Cage
    {
        $n = ++$this->sequence;
        $customer = Customer::firstOrCreate(['kode' => 'RACK'], ['nama' => 'Customer Rak']);
        $product = Product::firstOrCreate(['customer_id' => $customer->id, 'kode' => 'R-SKU'], ['deskripsi' => 'Produk Rak', 'uom' => 'dus']);
        $type = PalletType::firstOrCreate(['nama' => 'Cage Rak'], ['tare_kg' => 20]);
        $asset = CageAsset::create(['kode' => 'R-'.$n, 'barcode' => 'R-'.$n, 'pallet_type_id' => $type->id]);
        $order = InboundOrder::create(['customer_id' => $customer->id, 'tanggal' => today()]);

        return Cage::create(array_merge(['cage_asset_id' => $asset->id, 'pallet_type_id' => $type->id,
            'inbound_id' => $order->id, 'customer_id' => $customer->id, 'product_id' => $product->id,
            'gross_kg' => 120, 'tare_kg' => 20, 'net_kg' => 100, 'jumlah_dus_awal' => 10, 'jumlah_dus_sisa' => 10,
            'lot_no' => 'RAK-'.$n, 'tgl_masuk' => today(), 'status' => CageStatus::PENDING], $extra));
    }

    public function test_create_screen_prepares_inactive_rack_slot_without_inventing_vendor_load(): void
    {
        Livewire::test(CreateLocation::class)->fillForm(['layout_format' => 'rack', 'chamber' => '3',
            'rack_code' => 'A', 'rack_column' => 5, 'rack_level' => 2])->call('create')->assertHasNoFormErrors();
        $rack = Location::sole();
        $this->assertSame('3-A05-2', $rack->kode);
        $this->assertSame('rack', $rack->location_type);
        $this->assertSame(1, $rack->kapasitas);
        $this->assertSame('blocked', $rack->status);
        $this->assertNull($rack->max_weight_kg);
        $this->assertFalse($rack->canReceive());
        $this->assertDatabaseCount('cages', 0);
    }

    public function test_activation_requires_vendor_load_in_form_and_server(): void
    {
        Livewire::test(CreateLocation::class)->fillForm(['layout_format' => 'rack', 'chamber' => '3', 'rack_code' => 'A',
            'rack_column' => 5, 'rack_level' => 2, 'status' => 'normal'])->call('create')->assertHasFormErrors(['max_weight_kg' => 'required']);
        try {
            $this->rack(['status' => 'normal']);
            $this->fail('Rack activated without vendor load');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('max_weight_kg', $e->errors());
        }
        $this->assertDatabaseCount('locations', 0);
    }

    public function test_slot_capacity_geometry_and_unique_coordinate_are_enforced(): void
    {
        foreach ([['kapasitas' => 2], ['rack_code' => 'I'], ['rack_level' => 0], ['rack_column' => 100], ['max_weight_kg' => 0], ['block' => 'B']] as $invalid) {
            try {
                $this->rack($invalid);
                $this->fail('Invalid rack accepted');
            } catch (ValidationException) {
                $this->assertDatabaseCount('locations', 0);
            }
        }
        $rack = $this->rack();
        foreach ([['rack_level' => 3], ['rack_column' => 6], ['kode' => '3-A06-2'], ['location_type' => 'floor']] as $change) {
            try {
                $rack->fresh()->update($change);
                $this->fail('Existing rack coordinate changed');
            } catch (ValidationException) {
                $this->assertSame('3-A05-2', $rack->fresh()->kode);
            }
        }
        Livewire::test(CreateLocation::class)->fillForm(['layout_format' => 'rack', 'chamber' => '3', 'rack_code' => 'A',
            'rack_column' => 5, 'rack_level' => 2])->call('create')->assertHasFormErrors(['rack_level']);
    }

    public function test_supervisor_can_set_and_audit_vendor_load_then_activate_slot(): void
    {
        $rack = $this->rack();
        Livewire::test(EditLocation::class, ['record' => $rack->id])->fillForm(['max_weight_kg' => 200, 'status' => 'normal'])->call('save')->assertHasNoFormErrors();
        $this->assertSame('200.00', $rack->fresh()->max_weight_kg);
        $this->assertTrue($rack->fresh()->canReceive());
        $log = ActivityLog::where('aksi', 'location.settings')->sole();
        $this->assertEquals(200, $log->metadata['after']['max_weight_kg']);
    }

    public function test_one_cage_limit_and_gross_load_apply_to_placement_and_suggestions(): void
    {
        $rack = $this->rack(['status' => 'normal', 'max_weight_kg' => 120]);
        $first = $this->cage();
        $this->assertSame($rack->id, app(LocationSuggestionService::class)->suggest($first)->id);
        app(FloorLocationService::class)->place($first->id, $rack->id, $this->supervisor);
        $this->assertSame(1, $first->fresh()->stack_position);
        $this->assertFalse($rack->fresh()->canReceive());
        $second = $this->cage();
        try {
            app(FloorLocationService::class)->place($second->id, $rack->id, $this->supervisor);
            $this->fail('Second cage accepted in rack slot');
        } catch (\RuntimeException $e) {
            $this->assertSame('location-full', $e->getMessage());
        }
        $this->assertNull($second->fresh()->location_id);
    }

    public function test_overweight_is_rejected_and_checks_current_net_plus_tare_not_stale_gross(): void
    {
        $rack = $this->rack(['status' => 'normal', 'max_weight_kg' => 110]);
        $cage = $this->cage(['gross_kg' => 90]);
        $this->assertNull(app(LocationSuggestionService::class)->suggest($cage));
        try {
            app(FloorLocationService::class)->place($cage->id, $rack->id, $this->supervisor);
            $this->fail('Tare omitted from load');
        } catch (ValidationException $e) {
            $this->assertStringContainsString('120.00 kg', $e->getMessage());
        }
        $this->assertNull($cage->fresh()->location_id);
        $this->assertDatabaseCount('cage_location_movements', 0);
    }

    public function test_load_cannot_be_reduced_below_occupied_or_reserved_cage_weight(): void
    {
        $rack = $this->rack(['status' => 'normal', 'max_weight_kg' => 200]);
        $cage = $this->cage(['planned_location_id' => $rack->id]);
        foreach ([false, true] as $stored) {
            if ($stored) {
                app(FloorLocationService::class)->place($cage->id, $rack->id, $this->supervisor);
            }
            try {
                $rack->fresh()->update(['max_weight_kg' => 110]);
                $this->fail('Vendor limit below committed cage accepted');
            } catch (ValidationException $e) {
                $this->assertArrayHasKey('max_weight_kg', $e->errors());
            }
            $this->assertSame('200.00', $rack->fresh()->max_weight_kg);
            Livewire::test(EditLocation::class, ['record' => $rack->id])->fillForm(['max_weight_kg' => 110])->call('save')->assertHasFormErrors(['max_weight_kg']);
        }
    }

    public function test_inbound_overweight_rolls_back_new_order_and_movements_atomically(): void
    {
        $rack = $this->rack(['status' => 'normal', 'max_weight_kg' => 110]);
        $sample = $this->cage();
        $asset = $sample->cageAsset;
        $sample->delete();
        InboundOrder::query()->delete();
        try {
            app(InboundIntakeService::class)->store(null, ['customer_id' => $sample->customer_id, 'product_id' => $sample->product_id,
                'planned_location_id' => $rack->id, 'cage_asset_kode' => $asset->kode, 'gross_kg' => 120, 'tare_kg' => 20, 'jumlah_dus' => 10, 'lot_no' => 'RACK-LOAD'], $this->supervisor, (string) Str::uuid());
            $this->fail('Inbound accepted overweight rack reservation');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('planned_location_id', $e->errors());
        }
        $this->assertDatabaseCount('cages', 0);
        $this->assertDatabaseCount('inbound_orders', 0);
        $this->assertDatabaseCount('stock_movements', 0);
    }

    public function test_configuration_modal_keeps_validation_visible_and_can_activate_after_vendor_load_is_entered(): void
    {
        $rack = $this->rack();
        $page = Livewire::test(ListLocations::class);
        $page->callTableAction(EditAction::class, $rack, data: ['status' => 'normal'])->assertHasTableActionErrors(['max_weight_kg' => 'required']);
        $this->assertSame('blocked', $rack->fresh()->status);
        $page->callTableAction(EditAction::class, $rack, data: ['status' => 'normal', 'max_weight_kg' => 200])->assertHasNoTableActionErrors();
        $this->assertSame('200.00', $rack->fresh()->max_weight_kg);
        $this->assertSame('normal', $rack->fresh()->status);
        $this->cage(['planned_location_id' => $rack->id]);
        Livewire::test(ListLocations::class)->callTableAction(EditAction::class, $rack, data: ['max_weight_kg' => 110])->assertHasTableActionErrors(['max_weight_kg']);
        $this->assertSame('200.00', $rack->fresh()->max_weight_kg);
    }
}
