<?php

namespace Tests\Feature;

use App\CageStatus;
use App\FifoMode;
use App\Filament\Imports\LocationImporter;
use App\Filament\Pages\MoveCage;
use App\Filament\Pages\RoomMap;
use App\Filament\Resources\LocationResource\Pages\CreateLocation;
use App\Models\Cage;
use App\Models\CageAsset;
use App\Models\Customer;
use App\Models\InboundOrder;
use App\Models\Location;
use App\Models\OutboundLine;
use App\Models\OutboundOrder;
use App\Models\PalletType;
use App\Models\Pick;
use App\Models\Product;
use App\Models\StockMovement;
use App\Models\User;
use App\Services\FifoService;
use App\Services\FloorLaneService;
use App\Services\FloorLocationService;
use App\Services\LocationSuggestionService;
use App\Services\PartialPickService;
use App\Services\PdaPickService;
use App\Services\PickOverrideService;
use App\Services\StackAccessibilityService;
use Filament\Actions\Imports\Models\Import;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\TestCase;

class BlockLaneWorkflowTest extends TestCase
{
    use RefreshDatabase;

    private Customer $customer;

    private Product $product;

    private User $user;

    private int $sequence = 0;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->actingAs($this->user = User::factory()->supervisor()->create());
        $this->customer = Customer::create(['kode' => 'LANE', 'nama' => 'PT Uji Lajur', 'fifo_mode' => FifoMode::STRICT]);
        $this->product = Product::create(['customer_id' => $this->customer->id, 'kode' => 'L-SKU', 'deskripsi' => 'Barang Lajur', 'uom' => 'dus']);
    }

    private function location(int $depth, string $block = 'B', int $lane = 9, int $capacity = 2): Location
    {
        return Location::create(['chamber' => '5', 'block' => $block, 'lane' => $lane, 'depth' => $depth,
            'location_type' => 'floor', 'kapasitas' => $capacity, 'status' => 'normal']);
    }

    private function cage(?Location $location, array $extra = []): Cage
    {
        $n = ++$this->sequence;
        $pallet = PalletType::firstOrCreate(['nama' => 'Palet Lajur'], ['tare_kg' => 20]);
        $asset = CageAsset::create(['kode' => 'L-'.$n, 'barcode' => 'L-'.$n, 'pallet_type_id' => $pallet->id]);
        $order = InboundOrder::create(['customer_id' => $this->customer->id, 'tanggal' => today()]);
        $cage = Cage::create(array_merge(['cage_asset_id' => $asset->id, 'inbound_id' => $order->id,
            'customer_id' => $this->customer->id, 'product_id' => $this->product->id, 'pallet_type_id' => $pallet->id,
            'gross_kg' => 120, 'tare_kg' => 20, 'net_kg' => 100, 'jumlah_dus_awal' => 10, 'jumlah_dus_sisa' => 10,
            'location_id' => $location?->id, 'stack_position' => $location ? 1 : null, 'tgl_masuk' => today(),
            'lot_no' => 'LANE-'.$n, 'status' => $location ? CageStatus::STORED : CageStatus::PENDING], $extra));
        StockMovement::create(['cage_id' => $cage->id, 'tipe' => 'IN', 'dus' => 10, 'net_kg' => 100, 'tanggal' => today()]);

        return $cage;
    }

    private function pick(Cage $cage, bool $zoned = false): Pick
    {
        $order = OutboundOrder::create(['customer_id' => $cage->customer_id, 'tanggal' => today(), 'status' => 'proses', 'zoned_workflow' => $zoned]);
        $line = OutboundLine::create(['outbound_id' => $order->id, 'product_id' => $cage->product_id, 'qty_diminta' => 10, 'uom' => 'dus']);

        return Pick::create(['outbound_id' => $order->id, 'outbound_line_id' => $line->id, 'cage_id' => $cage->id, 'dus_rencana' => 10]);
    }

    public function test_block_code_and_explicit_geometry_are_generated_and_legacy_coordinates_stay_readable(): void
    {
        $front = $this->location(1);
        $back = $this->location(2);
        $this->assertSame('5-B17', $front->kode);
        $this->assertSame('5-B18', $back->kode);
        $this->assertSame(9, $front->lane);
        $this->assertSame(2, $back->depth);
        $this->assertSame($back->id, Location::findByBarcode('5-B18')->id);
        $legacy = Location::create(['kode' => '1-02-03', 'chamber' => '1', 'baris' => '02', 'kolom' => 3, 'kapasitas' => 2, 'status' => 'normal']);
        $this->assertFalse($legacy->usesBlockLayout());
        $this->assertSame($legacy->id, Location::findByBarcode('1-02-03')->id);
    }

    public function test_invalid_block_depth_number_and_existing_coordinate_changes_are_rejected(): void
    {
        foreach ([['block' => 'I'], ['block' => 'O'], ['depth' => 3], ['position_number' => 18]] as $extra) {
            try {
                Location::create(array_merge(['chamber' => '5', 'block' => 'B', 'lane' => 9, 'depth' => 1, 'location_type' => 'floor'], $extra));
                $this->fail('Invalid geometry accepted');
            } catch (ValidationException) {
                $this->assertDatabaseCount('locations', 0);
            }
        }
        $front = $this->location(1);
        try {
            $front->update(['lane' => 10]);
            $this->fail('Coordinates moved');
        } catch (ValidationException) {
            $this->assertSame(9, $front->fresh()->lane);
        }
    }

    public function test_location_form_creates_block_layout_and_derives_number_without_manual_code(): void
    {
        Livewire::test(CreateLocation::class)->fillForm(['layout_format' => 'block', 'chamber' => '5', 'block' => 'B', 'lane' => 9,
            'depth' => 2, 'location_type' => 'floor', 'kapasitas' => 2, 'status' => 'normal'])->call('create')->assertHasNoFormErrors();
        $this->assertDatabaseHas('locations', ['kode' => '5-B18', 'lane' => 9, 'depth' => 2, 'position_number' => 18]);
    }

    public function test_suggestion_fills_back_first_and_counts_pending_reservations(): void
    {
        $front = $this->location(1, capacity: 1);
        $back = $this->location(2, capacity: 1);
        $candidate = $this->cage(null);
        $this->assertSame($back->id, app(LocationSuggestionService::class)->suggest($candidate)->id);
        $candidate->update(['planned_location_id' => $back->id]);
        $next = $this->cage(null);
        $this->assertSame($front->id, app(LocationSuggestionService::class)->suggest($next)->id);
    }

    public function test_lane_homogeneity_includes_other_cell_pending_reservations_and_cannot_be_overridden_by_reason(): void
    {
        $front = $this->location(1);
        $back = $this->location(2);
        $this->cage(null, ['planned_location_id' => $back->id]);
        $other = Product::create(['customer_id' => $this->customer->id, 'kode' => 'L-OTHER', 'deskripsi' => 'Barang Lain', 'uom' => 'dus']);
        $candidate = $this->cage(null, ['product_id' => $other->id]);
        $this->assertNull(app(LocationSuggestionService::class)->suggest($candidate));
        try {
            app(FloorLocationService::class)->place($candidate->id, $front->id, $this->user, 'Alasan tidak boleh melewati aturan lajur');
            $this->fail('Mixed lane accepted');
        } catch (ValidationException $error) {
            $this->assertStringContainsString('satu customer dan satu SKU', $error->getMessage());
        }
        $this->assertNull($candidate->fresh()->location_id);
    }

    public function test_front_customer_assignment_is_respected_by_back_cell(): void
    {
        $front = $this->location(1);
        $back = $this->location(2);
        $other = Customer::create(['kode' => 'OTHER', 'nama' => 'PT Customer Lain']);
        $front->update(['assigned_customer_id' => $other->id]);
        $candidate = $this->cage(null);
        $this->assertNull(app(LocationSuggestionService::class)->suggest($candidate));
        try {
            app(FloorLaneService::class)->assertDestination($back, $candidate, 'destination');
            $this->fail('Assignment bypassed');
        } catch (ValidationException) {
            $this->assertNull($candidate->fresh()->location_id);
        }
    }

    public function test_physical_front_blocks_suggestion_pick_and_move_of_back_cage(): void
    {
        $front = $this->location(1);
        $back = $this->location(2);
        $other = $this->location(1, 'C', 1);
        $backCage = $this->cage($back, ['tgl_masuk' => today()->subDays(10)]);
        $frontCage = $this->cage($front);
        $access = app(StackAccessibilityService::class);
        $stacks = $access->buildStacks(collect([$backCage]));
        $this->assertFalse($access->isAccessible($backCage, $stacks));
        $this->assertSame($frontCage->id, $access->blocker($backCage, $stacks)->id);
        $this->assertTrue(app(FifoService::class)->pickPlan($this->customer->id, $this->product->id)['cages']->isEmpty());
        $pick = $this->pick($backCage);
        try {
            app(PartialPickService::class)->execute($pick, 10, null, $this->user);
            $this->fail('Back cage picked through front');
        } catch (\RuntimeException $error) {
            $this->assertSame('stock-inaccessible', $error->getMessage());
        }
        $this->assertNull($pick->fresh()->picked_at);
        try {
            app(FloorLocationService::class)->move($backCage, $other, $this->user, 'Pindah untuk pengujian');
            $this->fail('Blocked move accepted');
        } catch (ValidationException) {
            $this->assertSame($back->id, $backCage->fresh()->location_id);
        }
        $this->assertSame(0, StockMovement::where('tipe', 'OUT')->count());
    }

    public function test_fifo_waits_until_front_is_physically_empty_even_for_the_same_group(): void
    {
        $front = $this->location(1);
        $back = $this->location(2);
        $backCage = $this->cage($back);
        $frontCage = $this->cage($front);
        $ordered = app(FifoService::class)->availableCagesFifoOrder($this->customer->id, $this->product->id)->pluck('id')->all();
        $this->assertSame([$frontCage->id], $ordered);
        $frontCage->update(['location_id' => null, 'stack_position' => null, 'status' => CageStatus::PICKED]);
        $this->assertSame([$backCage->id], app(FifoService::class)->availableCagesFifoOrder($this->customer->id, $this->product->id)->pluck('id')->all());
    }

    public function test_zoned_fifo_does_not_bypass_side_access_for_an_older_back_cage(): void
    {
        $front = $this->location(1);
        $back = $this->location(2);
        $backCage = $this->cage($back, ['tgl_masuk' => today()->subDays(10)]);
        $this->cage($front);
        $pick = $this->pick($backCage, zoned: true);
        $order = $pick->outboundOrder;
        $pick->delete();
        $result = app(FifoService::class)->generatePickList($order);
        $this->assertSame(0, $order->picks()->count());
        $this->assertNotEmpty($result['lines'][0]['fifo_warning']);
        $this->assertSame(10, $result['lines'][0]['shortage_dus']);
    }

    public function test_front_placement_waits_for_pending_back_placement_then_both_can_complete(): void
    {
        $front = $this->location(1);
        $back = $this->location(2);
        $rear = $this->cage(null, ['planned_location_id' => $back->id]);
        $forward = $this->cage(null, ['planned_location_id' => $front->id]);
        try {
            app(FloorLocationService::class)->place($forward->id, $front->id, $this->user);
            $this->fail('Front trapped rear task');
        } catch (ValidationException $error) {
            $this->assertStringContainsString('petak belakang', $error->getMessage());
        }
        app(FloorLocationService::class)->place($rear->id, $back->id, $this->user);
        app(FloorLocationService::class)->place($forward->id, $front->id, $this->user);
        $this->assertSame($back->id, $rear->fresh()->location_id);
        $this->assertSame($front->id, $forward->fresh()->location_id);
        $this->assertCount(2, app(FloorLaneService::class)->lockLocations([$back->id]));
    }

    public function test_unknown_front_geometry_is_not_assumed_to_be_empty(): void
    {
        $back = $this->location(2);
        $candidate = $this->cage(null);
        $this->assertNull(app(LocationSuggestionService::class)->suggest($candidate));
        $this->assertFalse($back->canReceive());
    }

    public function test_block_import_uses_explicit_geometry_and_preserves_coordinates_on_update(): void
    {
        $import = Import::create(['file_name' => 'lane.csv', 'file_path' => 'lane.csv', 'importer' => LocationImporter::class, 'total_rows' => 2, 'user_id' => $this->user->id]);
        $map = array_combine(['kode', 'chamber', 'block', 'lane', 'depth', 'position_number', 'kapasitas', 'status'], ['kode', 'chamber', 'block', 'lane', 'depth', 'position_number', 'kapasitas', 'status']);
        $importer = new LocationImporter($import, $map, []);
        $importer(['chamber' => '5', 'block' => 'b', 'lane' => 9, 'depth' => 2, 'kapasitas' => 2, 'status' => 'normal']);
        $location = Location::where('kode', '5-B18')->sole();
        $this->assertSame(18, $location->position_number);
        $this->assertSame('B', $location->baris);
        $importer(['kode' => '5-B18', 'chamber' => '5', 'block' => 'B', 'lane' => 9, 'depth' => 2, 'kapasitas' => 3, 'status' => 'normal']);
        $this->assertDatabaseCount('locations', 1);
        $this->assertSame(3, $location->fresh()->kapasitas);
        try {
            $importer(['kode' => '5-B18', 'chamber' => '5', 'block' => 'B', 'lane' => 10, 'depth' => 2, 'kapasitas' => 3]);
            $this->fail('Wrong import geometry accepted');
        } catch (ValidationException) {
            $this->assertSame(9, $location->fresh()->lane);
        }
    }

    public function test_location_form_reports_duplicate_and_invalid_depth_in_visible_fields(): void
    {
        $this->location(2);
        Livewire::test(CreateLocation::class)->fillForm(['layout_format' => 'block', 'chamber' => '5', 'block' => 'B', 'lane' => 9,
            'depth' => 2, 'location_type' => 'floor', 'status' => 'normal'])->call('create')->assertHasFormErrors(['depth']);
        Livewire::test(CreateLocation::class)->fillForm(['layout_format' => 'block', 'chamber' => '5', 'block' => 'B', 'lane' => 50,
            'depth' => 2, 'location_type' => 'floor', 'status' => 'normal'])->call('create')->assertHasFormErrors(['depth']);
        $this->assertDatabaseCount('locations', 1);
    }

    public function test_move_picker_and_map_payload_preserve_block_identity(): void
    {
        $front = $this->location(1);
        $page = Livewire::test(MoveCage::class)->call('chooseDestination', $front->id)->assertSet('destinationRow', 'B');
        $this->assertSame(['B'], $page->get('destinationRows'));
        $this->assertSame($front->id, $page->get('destinationColumns')->sole()->id);
        $row = Livewire::test(RoomMap::class)->get('mapData')[0];
        $this->assertSame('B', $row['row']);
        $this->assertSame(9, $row['lane']);
        $this->assertSame(1, $row['depth']);
    }

    public function test_customer_assignment_cannot_conflict_with_occupied_or_reserved_peer(): void
    {
        $front = $this->location(1);
        $back = $this->location(2);
        $this->cage(null, ['planned_location_id' => $back->id]);
        $other = Customer::create(['kode' => 'ASSIGNED', 'nama' => 'PT Lain']);
        try {
            $front->update(['assigned_customer_id' => $other->id]);
            $this->fail('Peer reservation ignored');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('assigned_customer_id', $e->errors());
        }
        $this->assertNull($front->fresh()->assigned_customer_id);
    }

    public function test_supervisor_override_cannot_allocate_side_blocked_cage(): void
    {
        $front = $this->location(1);
        $back = $this->location(2);
        $other = $this->location(1, 'C', 1);
        $rear = $this->cage($back);
        $this->cage($front);
        $original = $this->cage($other);
        $pick = $this->pick($original);
        $this->assertFalse(app(PickOverrideService::class)->candidates($pick)->whereKey($rear->id)->exists());
        try {
            app(PickOverrideService::class)->replace($pick, $rear->id, 'Stok dipilih untuk pemeriksaan');
            $this->fail('Blocked override accepted');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('cage_id', $e->errors());
        }
        $this->assertSame($original->id, $pick->fresh()->cage_id);
    }

    public function test_reserved_front_stays_a_physical_blocker_during_fifo_planning(): void
    {
        $front = $this->location(1);
        $back = $this->location(2);
        $rear = $this->cage($back);
        $forward = $this->cage($front);
        $pick = $this->pick($forward);
        $pick->update(['dus_rencana' => 5]);
        $ordered = app(FifoService::class)->availableCagesFifoOrder($this->customer->id, $this->product->id)->pluck('id')->all();
        $this->assertSame([$forward->id], $ordered);
        $this->assertNotContains($rear->id, $ordered);
    }

    public function test_zoned_sync_rechecks_front_even_after_a_valid_claim(): void
    {
        $this->travelTo(now()->startOfSecond());
        $front = $this->location(1);
        $back = $this->location(2);
        $rear = $this->cage($back);
        $pick = $this->pick($rear, zoned: true);
        $room = User::factory()->forkliftDriver()->create(['forklift_zone' => 'room']);
        $device = (string) Str::uuid();
        $service = app(PdaPickService::class);
        $task = $service->claim($pick, $room, $device);
        $this->cage($front);
        try {
            $service->synchronize($pick, $room, ['event_id' => (string) Str::uuid(), 'device_id' => $device, 'claim_token' => $task['claim_token'],
                'operation' => 'room_prepare', 'barcode' => $task['scan_code'], 'quantity' => 10, 'unit' => 'dus', 'occurred_at' => now()->toISOString()]);
            $this->fail('Stale accessible claim bypassed front');
        } catch (ValidationException) {
            $this->assertNull($pick->fresh()->room_prepared_at);
        }
        $this->assertSame($back->id, $rear->fresh()->location_id);
        $this->assertDatabaseCount('forklift_events', 0);
    }
}
