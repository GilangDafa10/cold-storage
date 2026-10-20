<?php

namespace Tests\Feature;

use App\CageStatus;
use App\Filament\Pages\MoveCage;
use App\Filament\Pages\RoomMap;
use App\Filament\Pages\ScanPutaway;
use App\Models\Cage;
use App\Models\CageAsset;
use App\Models\CageLocationMovement;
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
use App\Services\FloorLocationService;
use App\Services\LocationBatchGenerator;
use App\Services\PartialPickService;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\TestCase;

class FloorLocationWorkflowTest extends TestCase
{
    use RefreshDatabase;

    private function cage(string $code): Cage
    {
        $customer = Customer::firstOrCreate(['kode' => 'QA'], ['nama' => 'Uji Lantai']);
        $product = Product::firstOrCreate(['customer_id' => $customer->id, 'kode' => 'SKU'], ['deskripsi' => 'Uji', 'uom' => 'dus']);
        $pallet = PalletType::firstOrCreate(['nama' => 'Uji'], ['tare_kg' => 20]);
        $asset = CageAsset::create(['kode' => $code, 'barcode' => $code, 'pallet_type_id' => $pallet->id]);
        $order = InboundOrder::create(['customer_id' => $customer->id, 'tanggal' => today()]);

        return Cage::create(['cage_asset_id' => $asset->id, 'customer_id' => $customer->id, 'product_id' => $product->id, 'inbound_id' => $order->id, 'pallet_type_id' => $pallet->id, 'jumlah_dus_awal' => 10, 'jumlah_dus_sisa' => 10, 'gross_kg' => 120, 'tare_kg' => 20, 'net_kg' => 100, 'lot_no' => 'QA', 'status' => CageStatus::PENDING, 'stock_status' => 'Normal', 'tgl_masuk' => today()]);
    }

    private function location(int $column, int $capacity = 3): Location
    {
        return Location::create(['kode' => Location::composeKode('4K', 3, $column), 'chamber' => '4K', 'baris' => '03', 'kolom' => $column, 'kapasitas' => $capacity, 'status' => 'normal']);
    }

    public function test_grid_generation_is_idempotent_and_never_uses_manual_levels(): void
    {
        $g = app(LocationBatchGenerator::class);
        $this->assertSame(6, $g->generate('4k', 3, 2, 4)['created']);
        $this->assertSame(6, $g->generate('4K', 3, 2, 4)['skipped']);
        $this->assertDatabaseHas('locations', ['kode' => '4K-03-02', 'baris' => '03', 'kolom' => 2, 'level' => null]);
        $this->assertSame(6, Location::count());
    }

    public function test_putaway_assigns_levels_and_move_preserves_stock_and_identity(): void
    {
        $user = User::factory()->supervisor()->create();
        $this->actingAs($user);
        $from = $this->location(1);
        $to = $this->location(2);
        $a = $this->cage('QA-A');
        $b = $this->cage('QA-B');
        $service = app(FloorLocationService::class);
        $service->place($a->id, $from->id, $user);
        $service->place($b->id, $from->id, $user);
        $this->assertSame(1, $a->fresh()->stack_position);
        $this->assertSame(2, $b->fresh()->stack_position);
        $date = $b->tgl_masuk->toDateString();
        $net = $b->net_kg;
        $asset = $b->cage_asset_id;
        $movement = $service->move($b->fresh(), $to, $user, 'Merapikan jalur pengambilan');
        $this->assertSame($to->id, $b->fresh()->location_id);
        $this->assertSame(1, $b->fresh()->stack_position);
        $this->assertSame($date, $b->fresh()->tgl_masuk->toDateString());
        $this->assertSame($net, $b->fresh()->net_kg);
        $this->assertSame($asset, $b->fresh()->cage_asset_id);
        $this->assertSame(0, StockMovement::count());
        $this->assertSame($from->id, $movement->from_location_id);
        $this->assertSame(2, $movement->from_position);
        $this->assertDatabaseHas('activity_logs', ['aksi' => 'location.move', 'record_id' => $movement->id, 'user_id' => $user->id]);
    }

    public function test_cage_below_another_cage_cannot_be_moved(): void
    {
        $user = User::factory()->supervisor()->create();
        $this->actingAs($user);
        $from = $this->location(1);
        $to = $this->location(2);
        $service = app(FloorLocationService::class);
        $a = $this->cage('QA-A');
        $b = $this->cage('QA-B');
        $service->place($a->id, $from->id, $user);
        $service->place($b->id, $from->id, $user);
        try {
            $service->move($a->fresh(), $to, $user, 'Pindah lokasi uji');
            $this->fail('Bottom cage must be blocked');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('cageId', $e->errors());
        }
        $this->assertSame(0, CageLocationMovement::count());
        $this->assertSame($from->id, $a->fresh()->location_id);
    }

    public function test_reserved_cage_cannot_move(): void
    {
        $user = User::factory()->supervisor()->create();
        $this->actingAs($user);
        $from = $this->location(1);
        $to = $this->location(2);
        $cage = $this->cage('QA-A');
        $service = app(FloorLocationService::class);
        $service->place($cage->id, $from->id, $user);
        $order = OutboundOrder::create(['customer_id' => $cage->customer_id, 'tanggal' => today()]);
        $line = OutboundLine::create(['outbound_id' => $order->id, 'product_id' => $cage->product_id, 'qty_diminta' => 1, 'uom' => 'dus']);
        Pick::create(['outbound_id' => $order->id, 'outbound_line_id' => $line->id, 'cage_id' => $cage->id, 'dus_rencana' => 1]);
        $this->expectException(ValidationException::class);
        $service->move($cage->fresh(), $to, $user, 'Pindah lokasi uji');
    }

    public function test_full_blocked_and_unmapped_destinations_reject_move(): void
    {
        $user = User::factory()->supervisor()->create();
        $this->actingAs($user);
        $from = $this->location(1);
        $to = $this->location(2, 1);
        $service = app(FloorLocationService::class);
        $a = $this->cage('QA-A');
        $b = $this->cage('QA-B');
        $service->place($a->id, $from->id, $user);
        $service->place($b->id, $to->id, $user);
        foreach ([[], ['kapasitas' => 3, 'status' => 'blocked'], ['status' => 'normal', 'kolom' => null]] as $change) {
            $to->update($change);
            try {
                $service->move($a->fresh(), $to, $user, 'Pindah lokasi uji');
                $this->fail('Destination should be rejected');
            } catch (ValidationException $e) {
                $this->assertArrayHasKey('destinationId', $e->errors());
            }
        }
        $this->assertSame(0, CageLocationMovement::count());
    }

    public function test_mapping_is_explicit_and_legacy_barcode_still_works(): void
    {
        $user = User::factory()->supervisor()->create();
        $this->actingAs($user);
        $old = Location::create(['kode' => 'OLD-L3', 'chamber' => '4K', 'level' => '3', 'kapasitas' => 3, 'status' => 'normal']);
        $this->assertNull($old->kolom);
        app(FloorLocationService::class)->map($old, '4K', 3, 5, $user);
        $this->assertSame('OLD-L3', $old->fresh()->legacy_kode);
        $this->assertSame('4K-03-05', $old->fresh()->kode);
        $cage = $this->cage('QA-A');
        Livewire::test(ScanPutaway::class)->call('scan', 'QA-A')->call('scan', 'OLD-L3');
        // A different physical location requires the existing override reason flow.
        if ($cage->fresh()->status === CageStatus::PENDING) {
            Livewire::test(ScanPutaway::class)->call('scan', 'QA-A')->call('scan', 'OLD-L3')->set('reason', 'lokasi_penuh')->call('confirmReason');
        }
        $this->assertSame($old->id, $cage->fresh()->location_id);
        $this->assertSame(1, $cage->fresh()->stack_position);
    }

    public function test_map_and_movement_are_accessible_to_forklift_but_not_gate_role(): void
    {
        $this->actingAs(User::factory()->forkliftDriver()->create());
        $this->location(1);
        Livewire::test(RoomMap::class)->assertSee('4K-03-01');
        Livewire::test(MoveCage::class)->assertSee('Pindahkan cage paling atas');
        $this->actingAs(User::factory()->gateSecurity()->create());
        $this->get(RoomMap::getUrl())->assertForbidden();
        $this->get(MoveCage::getUrl())->assertForbidden();
    }

    public function test_picked_cage_frees_floor_position_while_awaiting_gate_out(): void
    {
        $user = User::factory()->supervisor()->create();
        $this->actingAs($user);
        $from = $this->location(1, 2);
        $service = app(FloorLocationService::class);
        $a = $this->cage('QA-A');
        $b = $this->cage('QA-B');
        $c = $this->cage('QA-C');
        $service->place($a->id, $from->id, $user);
        $service->place($b->id, $from->id, $user);
        $b->update(['status' => CageStatus::PICKED, 'jumlah_dus_sisa' => 0]);
        $this->assertSame(1, $from->occupyingCages()->count());
        $this->assertFalse($from->isFull(null));
        $service->place($c->id, $from->id, $user);
        $this->assertSame(2, $c->fresh()->stack_position);
        $this->assertNull($b->fresh()->tgl_keluar);
    }

    public function test_pick_rechecks_floor_stack_after_allocation(): void
    {
        $user = User::factory()->supervisor()->create();
        $this->actingAs($user);
        $location = $this->location(1);
        $service = app(FloorLocationService::class);
        $a = $this->cage('QA-A');
        $b = $this->cage('QA-B');
        $service->place($a->id, $location->id, $user);
        $order = OutboundOrder::create(['customer_id' => $a->customer_id, 'tanggal' => today()]);
        $line = OutboundLine::create(['outbound_id' => $order->id, 'product_id' => $a->product_id, 'qty_diminta' => 10, 'uom' => 'dus']);
        $pick = Pick::create(['outbound_id' => $order->id, 'outbound_line_id' => $line->id, 'cage_id' => $a->id, 'dus_rencana' => 10]);
        $service->place($b->id, $location->id, $user);
        try {
            app(PartialPickService::class)->execute($pick, 10, null, $user);
            $this->fail('Buried cage must not be picked');
        } catch (\RuntimeException $e) {
            $this->assertSame('stock-inaccessible', $e->getMessage());
        }
        $this->assertNull($pick->fresh()->picked_at);
        $this->assertSame(10, $a->fresh()->jumlah_dus_sisa);
    }

    public function test_room_map_exposes_actual_coordinates_levels_and_capacity_without_guessing_legacy_positions(): void
    {
        $user = User::factory()->forkliftDriver()->create();
        $this->actingAs($user);
        $location = $this->location(5, 4);
        $legacy = Location::create(['kode' => 'OLD-L1', 'chamber' => 'A', 'status' => 'normal']);
        $cage = $this->cage('MAP-A');
        app(FloorLocationService::class)->place($cage->id, $location->id, $user);

        $page = Livewire::test(RoomMap::class);
        $data = $page->instance()->mapData;
        $mapped = collect($data)->firstWhere('id', $location->id);
        $this->assertSame([1], $mapped['levels']);
        $this->assertSame([['id' => $cage->id, 'level' => 1, 'code' => 'MAP-A', 'type' => 'Uji', 'shape' => 'neutral']], $mapped['cages']);
        $this->assertSame(3, $mapped['row']);
        $this->assertSame(5, $mapped['column']);
        $this->assertSame(1, $mapped['count']);
        $this->assertSame('occupied', $mapped['tone']);
        $this->assertSame(0, collect($data)->firstWhere('id', $legacy->id)['column']);
        $this->assertArrayNotHasKey('price', $mapped);
        $page->call('showLocation', $location->id)->assertSet('selectedLocationId', $location->id);
        $page->call('showLocation', $legacy->id)->assertSet('selectedLocationId', $legacy->id);
    }

    public function test_room_map_uses_each_physical_assets_type_for_its_actual_level(): void
    {
        $user = User::factory()->forkliftDriver()->create();
        $this->actingAs($user);
        $location = $this->location(1);
        $expected = [];
        foreach (['Pallet Kayu Standar' => 'wood', 'Pallet Plastik Food Grade' => 'plastic', 'Cage Besi' => 'metal'] as $name => $shape) {
            $cage = $this->cage('TYPE-'.Cage::count());
            $type = PalletType::create(['nama' => $name, 'tare_kg' => 20]);
            // The asset is authoritative, even if the stock cycle has an older type.
            $cage->cageAsset->update(['pallet_type_id' => $type->id]);
            app(FloorLocationService::class)->place($cage->id, $location->id, $user);
            $expected[] = ['id' => $cage->id, 'level' => count($expected) + 1, 'code' => $cage->cageAsset->kode, 'type' => $name, 'shape' => $shape];
        }
        $data = Livewire::test(RoomMap::class)->instance()->mapData;
        $actual = collect(collect($data)->firstWhere('id', $location->id)['cages'])->sortBy('level')->values()->all();
        $this->assertSame($expected, $actual);
        $this->assertSame('neutral', (new PalletType(['nama' => 'Tipe tanpa keterangan']))->mapShape());
    }

    public function test_room_map_opens_only_the_clicked_cage_and_can_return_to_location_details(): void
    {
        $user = User::factory()->forkliftDriver()->create();
        $this->actingAs($user);
        $location = $this->location(1);
        $a = $this->cage('CLICK-BOTTOM');
        $b = $this->cage('CLICK-TOP');
        app(FloorLocationService::class)->place($a->id, $location->id, $user);
        app(FloorLocationService::class)->place($b->id, $location->id, $user);
        Livewire::test(RoomMap::class)->call('showCage', $location->id, $a->id)
            ->assertSet('selectedCageId', $a->id)->assertSee('CLICK-BOTTOM')->assertDontSeeHtml('<strong>CLICK-TOP</strong>')
            ->assertDispatched('open-modal', id: 'room-location-detail')
            ->call('showCage', $location->id, $b->id)->assertSet('selectedCageId', $b->id)
            ->assertSee('CLICK-TOP')->assertDontSeeHtml('<strong>CLICK-BOTTOM</strong>')
            ->call('showLocation', $location->id)->assertSet('selectedCageId', null)
            ->assertSee('CLICK-BOTTOM')->assertSee('CLICK-TOP');
    }

    public function test_room_map_rejects_stale_or_unrelated_cage_selection(): void
    {
        $user = User::factory()->forkliftDriver()->create();
        $this->actingAs($user);
        $from = $this->location(1);
        $to = $this->location(2);
        $cage = $this->cage('CLICK-MOVED');
        app(FloorLocationService::class)->place($cage->id, $from->id, $user);
        app(FloorLocationService::class)->move($cage->fresh(), $to, $user, 'Uji pindah');
        $this->expectException(ModelNotFoundException::class);
        Livewire::test(RoomMap::class)->call('showCage', $from->id, $cage->id);
    }

    public function test_room_map_keeps_explicit_room_scope(): void
    {
        $this->actingAs(User::factory()->supervisor()->create());
        $location = $this->location(5);
        $this->expectException(ModelNotFoundException::class);
        Livewire::test(RoomMap::class)->set('room', 'OTHER')->call('showLocation', $location->id);
    }
}
