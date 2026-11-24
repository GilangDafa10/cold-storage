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
use App\Models\Setting;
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
use Illuminate\Support\Facades\DB;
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
        $order = InboundOrder::create(['customer_id' => $extra['customer_id'] ?? $this->customer->id, 'tanggal' => today()]);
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
        Setting::current()->update(['max_stack_height' => 1]);
        $front = $this->location(1);
        $back = $this->location(2);
        $candidate = $this->cage(null);
        $this->assertSame($back->id, app(LocationSuggestionService::class)->suggest($candidate)->id);
        $candidate->update(['planned_location_id' => $back->id]);
        $next = $this->cage(null);
        $this->assertSame($front->id, app(LocationSuggestionService::class)->suggest($next)->id);
    }

    public function test_rear_first_rechecks_a_saved_front_plan_and_rejects_a_manual_override_until_the_back_is_full(): void
    {
        Setting::current()->update(['max_stack_height' => 2]);
        $front = $this->location(1, 'A', 1);
        $back = $this->location(2, 'A', 1);
        $candidate = $this->cage(null, ['planned_location_id' => $front->id]);
        $locations = app(LocationSuggestionService::class);
        $floors = app(FloorLocationService::class);

        $this->assertSame($back->id, $locations->forPutaway($candidate)?->id);
        $this->assertSame([$back->id], $locations->availableLocations('5', $candidate->id)->modelKeys());
        $this->cage($back);
        try {
            $floors->place($candidate->id, $front->id, $this->user, 'Pilih lokasi secara manual');
            $this->fail('Petak depan diterima saat petak belakang masih dapat diisi.');
        } catch (ValidationException $error) {
            $this->assertStringContainsString('petak belakang', $error->errors()['scannedLocationId'][0]);
        }
        $this->assertNull($candidate->fresh()->location_id);
        $floors->place($candidate->id, $back->id, $this->user, 'Isi belakang sesuai urutan');
        $this->assertSame(2, $candidate->fresh()->stack_position);
        $next = $this->cage(null);
        $this->assertSame($front->id, $locations->forPutaway($next)?->id);
        $floors->place($next->id, $front->id, $this->user);
        $this->assertSame($front->id, $next->fresh()->location_id);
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
        $availability = app(FloorLocationService::class)->destinationAvailability(collect([$back]), $candidate);
        $this->assertSame('unavailable', $availability[$back->id]['state']);
        $this->assertSame('Lajur khusus pelanggan lain', $availability[$back->id]['short_reason']);
        $this->assertNull(app(LocationSuggestionService::class)->suggest($candidate));
        try {
            app(FloorLaneService::class)->assertDestination($back, $candidate, 'destination');
            $this->fail('Assignment bypassed');
        } catch (ValidationException) {
            $this->assertNull($candidate->fresh()->location_id);
        }
    }

    public function test_lane_accepts_an_arrival_exactly_seven_days_either_side_of_existing_stock(): void
    {
        Setting::current()->update(['max_stack_height' => 1]);
        $front = $this->location(1, 'A', 1);
        $back = $this->location(2, 'A', 1);
        $this->assertSame('5-A01', $front->kode);
        $this->assertSame('5-A02', $back->kode);
        $this->cage($back, ['tgl_masuk' => '2026-11-12']);

        $candidate = $this->cage(null);
        foreach (['2026-11-04' => false, '2026-11-05' => true, '2026-11-19' => true, '2026-11-20' => false] as $date => $accepted) {
            $candidate->tgl_masuk = $date;
            $this->assertSame($accepted, Location::whereKey($front->id)->compatibleWith($candidate)->exists(), $date);
        }
        $candidate->update(['tgl_masuk' => '2026-11-05']);
        app(FloorLocationService::class)->place($candidate->id, $front->id, $this->user);
        $this->assertSame($front->id, $candidate->fresh()->location_id);
    }

    public function test_active_reservations_keep_an_incompatible_arrival_out_of_the_other_cell_until_released(): void
    {
        $front = $this->location(1);
        $back = $this->location(2);
        $candidate = $this->cage(null, ['tgl_masuk' => '2026-11-17']);
        $reserved = $this->cage(null, ['planned_location_id' => $front->id, 'tgl_masuk' => '2026-11-09']);
        foreach ([
            ['status' => CageStatus::PENDING],
            ['status' => CageStatus::PARTIAL, 'return_pending_at' => now()],
            ['status' => CageStatus::STORED, 'return_pending_at' => null, 'in_transit_at' => now()],
        ] as $state) {
            $reserved->update($state);
            $this->assertNull(app(LocationSuggestionService::class)->suggest($candidate));
            try {
                app(FloorLocationService::class)->place($candidate->id, $back->id, $this->user, 'Lokasi alternatif dari operator');
                $this->fail('An incompatible arrival was placed over an active reservation');
            } catch (ValidationException $error) {
                $this->assertArrayHasKey('scannedLocationId', $error->errors());
            }
            $this->assertNull($candidate->fresh()->location_id);
            $this->assertSame(CageStatus::PENDING, $candidate->fresh()->status);
        }
        $reserved->update(['status' => CageStatus::OUT, 'in_transit_at' => null]);
        $this->assertSame($back->id, app(LocationSuggestionService::class)->suggest($candidate)?->id);
        app(FloorLocationService::class)->place($candidate->id, $back->id, $this->user);
        $this->assertSame($back->id, $candidate->fresh()->location_id);
    }

    public function test_a_middle_date_cannot_extend_a_legacy_mixed_lane_and_stock_can_still_leave_it(): void
    {
        $front = $this->location(1, 'A', 1);
        $back = $this->location(2, 'A', 1);
        $alternative = $this->location(1, 'A', 2);
        $this->cage($back, ['tgl_masuk' => '2026-11-01']);
        $top = $this->cage($back, ['tgl_masuk' => '2026-11-15', 'stack_position' => 2]);
        $candidate = $this->cage(null, ['tgl_masuk' => '2026-11-08', 'planned_location_id' => $front->id]);

        $this->assertFalse(Location::whereKey($front->id)->compatibleWith($candidate)->exists());
        $this->assertSame($alternative->id, app(LocationSuggestionService::class)->suggest($candidate)?->id);
        app(FloorLocationService::class)->move($top, $alternative, $this->user, 'Pisahkan kelompok tanggal masuk lama');
        $this->assertSame($alternative->id, $top->fresh()->location_id);
        $this->assertTrue(Location::whereKey($front->id)->compatibleWith($candidate)->exists());
        app(FloorLocationService::class)->place($candidate->id, $back->id, $this->user, 'Isi petak belakang yang masih tersedia');
        $this->assertSame($back->id, $candidate->fresh()->location_id);
    }

    public function test_arrival_date_conflicts_stay_within_the_same_floor_lane(): void
    {
        $front = $this->location(1, 'A', 1);
        $back = $this->location(2, 'A', 1);
        $this->cage($back, ['tgl_masuk' => today()->subDays(8)]);
        $nextLane = $this->location(1, 'A', 2);
        $otherBlock = $this->location(1, 'B', 1);
        $otherRoom = Location::create(['chamber' => '4', 'block' => 'A', 'lane' => 1, 'depth' => 1, 'kapasitas' => 2]);
        $legacy = Location::create(['kode' => '5-03-01', 'chamber' => '5', 'baris' => '03', 'kolom' => 1, 'kapasitas' => 2]);
        $this->cage($legacy, ['tgl_masuk' => today()->subDays(20)]);

        $preview = new Cage(['customer_id' => $this->customer->id, 'product_id' => $this->product->id]);
        $ids = Location::compatibleWith($preview)->pluck('id')->all();
        $this->assertNotContains($front->id, $ids);
        $this->assertNotContains($back->id, $ids);
        $this->assertEqualsCanonicalizing([$nextLane->id, $otherBlock->id, $otherRoom->id, $legacy->id], $ids);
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
        Setting::current()->update(['max_stack_height' => 1]);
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

    public function test_a_single_front_cell_and_a_lane_with_a_blocked_rear_can_still_receive(): void
    {
        $single = $this->location(1, 'A', 1);
        $front = $this->location(1, 'B', 1);
        $this->location(2, 'B', 1)->update(['status' => 'blocked']);
        foreach ([$single, $front] as $destination) {
            $cage = $this->cage(null);
            $placed = app(FloorLocationService::class)->place($cage->id, $destination->id, $this->user);
            $this->assertSame($destination->id, $placed->location_id);
        }
    }

    public function test_moving_the_rear_cage_cannot_close_access_to_the_slot_it_would_vacate(): void
    {
        Setting::current()->update(['max_stack_height' => 1]);
        $front = $this->location(1);
        $back = $this->location(2);
        $cage = $this->cage($back);
        $floor = app(FloorLocationService::class);
        $this->assertSame('unavailable', $floor->destinationAvailability(collect([$front]), $cage)[$front->id]['state']);
        try {
            $floor->move($cage, $front, $this->user, 'Pindah dalam satu lajur');
            $this->fail('Moving the rear cage to the front would leave a gap behind it.');
        } catch (ValidationException $error) {
            $this->assertArrayHasKey('destinationId', $error->errors());
        }
        $this->assertSame($back->id, $cage->fresh()->location_id);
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
        $this->assertSame(8, $location->fresh()->kapasitas);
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

    public function test_move_picker_renders_distinct_block_codes_and_preserves_legacy_rows(): void
    {
        $a = $this->location(1, 'A', 1);
        $b = $this->location(1, 'B', 1);
        $legacy = Location::create(['kode' => '5-03-01', 'chamber' => '5', 'baris' => '03', 'kolom' => 1, 'kapasitas' => 3, 'status' => 'normal']);
        $page = Livewire::test(MoveCage::class)->assertSee('Blok A')->assertSee('Blok B')
            ->assertSee('Baris 03')->assertDontSee('Baris 00');
        $document = new \DOMDocument;
        @$document->loadHTML($page->html());
        $xpath = new \DOMXPath($document);
        foreach ([$a->kode => $a->kode, $b->kode => $b->kode, $legacy->kode => '03-01'] as $code => $label) {
            $buttons = $xpath->query('//button[@data-move-location="'.$code.'"]');
            $this->assertSame(1, $buttons->length);
            $this->assertSame($label, trim($buttons->item(0)->textContent));
        }
        $page->call('chooseDestination', $b->id)->assertSet('destinationId', $b->id)->assertSet('destinationRow', 'B');
        $this->assertDatabaseCount('cage_location_movements', 0);
    }

    public function test_move_picker_disables_side_blocked_destination_and_rejects_it_before_confirmation(): void
    {
        $front = $this->location(1, 'B', 1);
        $rear = $this->location(2, 'B', 1);
        $blocker = $this->cage($front);
        $source = $this->location(1, 'C', 1);
        $cage = $this->cage($source);
        $page = Livewire::test(MoveCage::class)->set('barcode', $cage->cage_id)->call('findCage');
        $this->assertSame('unavailable', $page->get('destinationAvailability')[$rear->id]['state']);
        $this->assertSame('Akses depan belum tersedia', $page->get('destinationAvailability')[$rear->id]['short_reason']);
        $page->assertSee('Akses belakang terhalang');
        $document = new \DOMDocument;
        @$document->loadHTML($page->html());
        $button = (new \DOMXPath($document))->query('//button[@data-move-location="'.$rear->kode.'"]')->item(0);
        $this->assertTrue($button->hasAttribute('disabled'));
        $this->assertStringContainsString('Akses belakang', $button->getAttribute('title'));
        $page->call('chooseDestination', $rear->id)->assertHasErrors('destinationId')->assertSet('destinationId', null)->assertSet('reason', '');
        $this->assertSame($source->id, $cage->fresh()->location_id);
        $this->assertDatabaseCount('cage_location_movements', 0);
        $this->assertDatabaseCount('stock_movements', 2);
        $blocker->update(['location_id' => null, 'stack_position' => null, 'in_transit_at' => now()]);
        $page->call('$refresh');
        $this->assertSame('available', $page->get('destinationAvailability')[$rear->id]['state']);
        $page->call('chooseDestination', $rear->id)->assertHasNoErrors()->assertSet('destinationId', $rear->id);
    }

    public function test_move_picker_short_reason_uses_the_actual_date_span_including_pending_peer_stock(): void
    {
        $front = $this->location(1, 'A', 1);
        $back = $this->location(2, 'A', 1);
        $candidate = $this->cage($this->location(1, 'B', 1), ['tgl_masuk' => '2026-11-09']);
        $this->cage(null, ['planned_location_id' => $back->id, 'tgl_masuk' => '2026-11-01']);

        $picker = app(FloorLocationService::class);
        $availability = $picker->destinationAvailability(collect([$front, $back]), $candidate);
        foreach ([$front, $back] as $cell) {
            $this->assertSame('Selisih 8 hari · maks. 7', $availability[$cell->id]['short_reason']);
        }

        $this->cage($back, ['tgl_masuk' => '2026-11-15']);
        $availability = $picker->destinationAvailability(collect([$front]), $candidate);
        $this->assertSame('Selisih 14 hari · maks. 7', $availability[$front->id]['short_reason']);
    }

    public function test_move_picker_reports_customer_and_sku_mismatches_without_a_fifo_warning(): void
    {
        $skuLane = $this->location(1, 'A', 1);
        $customerLane = $this->location(1, 'A', 2);
        $candidate = $this->cage($this->location(1, 'B', 1));
        $otherSku = Product::create(['customer_id' => $this->customer->id, 'kode' => 'L-OTHER', 'deskripsi' => 'SKU lain', 'uom' => 'dus']);
        $this->cage($this->location(2, 'A', 1), ['product_id' => $otherSku->id]);
        $otherCustomer = Customer::create(['kode' => 'OTHER', 'nama' => 'PT Customer Lain']);
        $theirSku = Product::create(['customer_id' => $otherCustomer->id, 'kode' => 'C-OTHER', 'deskripsi' => 'Produk pelanggan lain', 'uom' => 'dus']);
        $this->cage($this->location(2, 'A', 2), ['customer_id' => $otherCustomer->id, 'product_id' => $theirSku->id]);

        $availability = app(FloorLocationService::class)->destinationAvailability(collect([$skuLane, $customerLane]), $candidate);
        $this->assertSame('SKU berbeda', $availability[$skuLane->id]['short_reason']);
        $this->assertSame('Pelanggan berbeda', $availability[$customerLane->id]['short_reason']);
    }

    public function test_map_and_stack_access_both_respect_offline_claims_and_recover_when_claim_clears(): void
    {
        $front = $this->location(1, 'B', 1);
        $rear = $this->location(2, 'B', 1);
        $cage = $this->cage($rear);
        $pending = $this->cage(null, ['planned_location_id' => $front->id, 'putaway_device_id' => (string) Str::uuid(), 'putaway_claim_token' => (string) Str::uuid()]);
        $rows = collect(Livewire::test(RoomMap::class)->get('mapData'))->keyBy('id');
        $this->assertFalse($rows[$rear->id]['side_accessible']);
        $this->assertStringContainsString('offline', $rows[$rear->id]['access_message']);
        $this->assertFalse($rows[$front->id]['side_accessible']);
        $this->assertSame(0, $rows[$front->id]['count']);
        $access = app(StackAccessibilityService::class);
        $this->assertFalse($access->isAccessible($cage, $access->buildStacks(collect([$cage]))));
        $pending->update(['putaway_device_id' => null, 'putaway_claim_token' => null]);
        $fresh = collect(Livewire::test(RoomMap::class)->get('mapData'))->firstWhere('id', $rear->id);
        $this->assertTrue($fresh['side_accessible']);
        $this->assertNull($fresh['access_message']);
        $this->assertTrue($access->isAccessible($cage, $access->buildStacks(collect([$cage]))));
    }

    public function test_move_search_query_count_stays_bounded_across_twenty_distinct_rear_locations(): void
    {
        $add = function (int $lane): void {
            $this->location(1, 'J', $lane);
            $this->cage($this->location(2, 'J', $lane));
        };
        $measure = function (): array {
            DB::enableQueryLog();
            DB::flushQueryLog();
            $page = new MoveCage;
            $page->barcode = 'L-';
            $suggestions = $page->cageSuggestions();
            $count = count(DB::getQueryLog());
            DB::disableQueryLog();

            return [$count, $suggestions];
        };
        $add(1);
        [$single] = $measure();
        foreach (range(2, 20) as $lane) {
            $add($lane);
        }
        [$many, $suggestions] = $measure();
        $this->assertCount(20, $suggestions);
        $this->assertTrue(collect($suggestions)->every(fn ($row) => $row['selectable']));
        $this->assertLessThanOrEqual($single + 2, $many);
        $this->assertLessThanOrEqual(12, $many);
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
