<?php

namespace Tests\Feature;

use App\CageStatus;
use App\Filament\Pages\RoomMap;
use App\Filament\Pages\ScanGateOut;
use App\Livewire\Pda\Move;
use App\Livewire\Pda\Putaway;
use App\Models\ActivityLog;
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
use App\Services\PartialPickService;
use App\Services\PdaDeviceService;
use App\Services\PdaPickService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\TestCase;

class PdaOfflineTest extends TestCase
{
    use RefreshDatabase;

    private User $driver;

    private string $device;

    private Pick $pick;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(now()->startOfSecond());
        $this->driver = User::factory()->create(['role' => 'forklift_driver']);
        $this->actingAs($this->driver);
        $this->device = (string) Str::uuid();
        $customer = Customer::create(['kode' => 'PDA', 'nama' => 'Customer rahasia']);
        $product = Product::create(['customer_id' => $customer->id, 'kode' => 'PDA-SKU', 'deskripsi' => 'Uji', 'uom' => 'dus']);
        $pallet = PalletType::create(['nama' => 'PDA', 'tare_kg' => 20]);
        $asset = CageAsset::create(['kode' => 'PDA-0001', 'barcode' => 'PDA-0001', 'pallet_type_id' => $pallet->id]);
        $inbound = InboundOrder::create(['customer_id' => $customer->id, 'tanggal' => today()]);
        $location = Location::create(['kode' => '4K-03-05', 'chamber' => '4K', 'baris' => '03', 'kolom' => 5, 'kapasitas' => 3, 'status' => 'normal']);
        $cage = Cage::create(['cage_asset_id' => $asset->id, 'customer_id' => $customer->id, 'product_id' => $product->id, 'inbound_id' => $inbound->id,
            'pallet_type_id' => $pallet->id, 'jumlah_dus_awal' => 10, 'jumlah_dus_sisa' => 10, 'gross_kg' => 120, 'tare_kg' => 20, 'net_kg' => 100,
            'lot_no' => 'PDA', 'status' => CageStatus::STORED, 'stock_status' => 'Normal', 'tgl_masuk' => today(), 'location_id' => $location->id, 'stack_position' => 1]);
        $order = OutboundOrder::create(['customer_id' => $customer->id, 'tanggal' => today(), 'status' => 'proses']);
        $line = OutboundLine::create(['outbound_id' => $order->id, 'product_id' => $product->id, 'qty_diminta' => 10, 'uom' => 'dus']);
        $this->pick = Pick::create(['outbound_id' => $order->id, 'outbound_line_id' => $line->id, 'cage_id' => $cage->id, 'dus_rencana' => 10]);
        app(PdaDeviceService::class)->run($this->driver, $this->device, fn () => null);
    }

    public function test_snapshot_keeps_distinct_orders_for_one_cage_and_removes_only_the_completed_pick(): void
    {
        $order = OutboundOrder::create(['customer_id' => $this->pick->cage->customer_id, 'tanggal' => today(), 'status' => 'proses']);
        $line = OutboundLine::create(['outbound_id' => $order->id, 'product_id' => $this->pick->cage->product_id, 'qty_diminta' => 5, 'uom' => 'dus']);
        $second = Pick::create(['outbound_id' => $order->id, 'outbound_line_id' => $line->id, 'cage_id' => $this->pick->cage_id, 'dus_rencana' => 5]);
        $service = app(PdaPickService::class);
        $tasks = collect($service->snapshot($this->driver, $this->device)['tasks']);
        $this->assertSame([$this->pick->id, $second->id], $tasks->pluck('id')->all());
        $this->assertCount(2, $tasks->pluck('order_no')->unique());
        $this->assertCount(1, $tasks->pluck('code')->unique());
        $this->pick->update(['picked_at' => now(), 'gateout_at' => now()]);
        $tasks = $service->snapshot($this->driver, $this->device)['tasks'];
        $this->assertSame([$second->id], array_column($tasks, 'id'));
        $this->assertSame($order->no, $tasks[0]['order_no']);
    }

    public function test_pda_refresh_after_legacy_exit_correction_keeps_only_the_other_order_on_the_same_cage(): void
    {
        $cage = $this->pick->cage;
        $firstOrder = $this->pick->outboundOrder;
        $this->pick->outboundLine->update(['qty_diminta' => 4]);
        $this->pick->update(['dus_rencana' => 4]);
        $secondOrder = OutboundOrder::create(['customer_id' => $cage->customer_id, 'tanggal' => today(), 'status' => 'proses']);
        $line = OutboundLine::create(['outbound_id' => $secondOrder->id, 'product_id' => $cage->product_id, 'qty_diminta' => 5, 'uom' => 'dus']);
        $second = Pick::create(['outbound_id' => $secondOrder->id, 'outbound_line_id' => $line->id, 'cage_id' => $cage->id, 'dus_rencana' => 5]);
        $url = '/cold-storage/pda/api?device_id='.$this->device;
        $tasks = collect($this->getJson($url)->assertOk()->json('data.tasks'));
        $this->assertSame([$this->pick->id, $second->id], $tasks->pluck('id')->all());
        $this->assertSame([$firstOrder->no, $secondOrder->no], $tasks->pluck('order_no')->all());
        $this->assertCount(1, $tasks->pluck('code')->unique());

        $admin = User::factory()->admin()->create();
        $this->actingAs($admin);
        app(PartialPickService::class)->execute($this->pick, 4, 80, $admin);
        Livewire::test(ScanGateOut::class)
            ->call('scan', $cage->receipt_number)->assertSet('scannedPickId', $this->pick->id)
            ->set('exitReason', 'Koreksi sesuai surat jalan')
            ->call('confirmExit')->assertSet('status', 'success');

        $this->actingAs($this->driver);
        $this->getJson($url)->assertOk()
            ->assertJsonCount(1, 'data.tasks')
            ->assertJsonPath('data.tasks.0.id', $second->id)
            ->assertJsonPath('data.tasks.0.order_no', $secondOrder->no)
            ->assertJsonPath('data.tasks.0.code', $cage->cage_id);
        $this->assertNotNull($this->pick->fresh()->gateout_at);
        $this->assertNull($second->fresh()->gateout_at);
        $this->assertSame(6, $cage->fresh()->jumlah_dus_sisa);
        $this->assertSame(1, StockMovement::where('tipe', 'OUT')->count());
    }

    public function test_unknown_cage_uses_banner_without_inline_message_on_move(): void
    {
        $page = Livewire::test(Move::class)->call('scan', 'NO-SUCH-CAGE-UI')
            ->assertSet('status', 'error')->assertSet('cageId', null);
        $message = $page->get('message');
        $this->assertNotEmpty($message);
        $page->assertDispatched('scan-fed-back', status: 'error', message: $message);
        $this->assertStringNotContainsString($message, strip_tags($page->html()));
    }

    public function test_unknown_cage_uses_banner_without_inline_message_on_putaway(): void
    {
        $page = Livewire::test(Putaway::class)->call('scan', 'NO-SUCH-CAGE-UI')
            ->assertSet('status', 'error')->assertSet('scannedCageId', null);
        $message = $page->get('message');
        $this->assertNotEmpty($message);
        $page->assertDispatched('scan-fed-back', status: 'error', message: $message);
        $this->assertStringNotContainsString($message, strip_tags($page->html()));
    }

    public function test_online_menus_keep_private_livewire_content_out_of_offline_shell(): void
    {
        foreach (['putaway', 'move'] as $menu) {
            $response = $this->get(route('pda.menu', $menu))->assertOk();
            $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'));
            $response->assertSee('pd-header')->assertSee('pd-online-menu');
            $response->assertSee('data-camera-tile="true"', false)->assertSee('Ketuk untuk langsung mulai scan');
        }
        $this->followingRedirects()->get(route('pda.workspace'))->assertOk()->assertDontSee('wire:snapshot', false)
            ->assertSee('Antrean sinkronisasi')->assertSee('id="pda-camera" class="pd-scan-tile"', false)
            ->assertSee('Ketik kode manual')->assertDontSee('Cara scan lainnya')->assertDontSee('id="pda-scan-alternatives"', false);
        $this->get(route('pda.worker'))->assertOk()->assertDontSee('/menus/putaway', false)->assertDontSee('/menus/move', false);
    }

    public function test_online_menus_reject_inactive_and_other_roles(): void
    {
        foreach (['admin', 'supervisor', 'gate_security'] as $role) {
            $this->actingAs(User::factory()->create(['role' => $role]));
            $this->get(route('pda.menu', 'putaway'))->assertForbidden();
            $this->get(route('pda.menu', 'move'))->assertForbidden();
        }
        $this->driver->update(['is_active' => false]);
        $this->actingAs($this->driver)->get(route('pda.menu', 'putaway'))->assertRedirect();
        Livewire::test(Move::class)->assertForbidden();
    }

    public function test_pda_move_uses_existing_stack_lookup_and_revalidates_role_on_update(): void
    {
        $component = Livewire::test(Move::class)
            ->call('scan', $this->pick->cage->cage_id)->assertSet('cageId', $this->pick->cage_id)->assertSet('status', 'success')
            ->set('reason', '')->call('move')->assertHasErrors(['destinationRoom', 'destinationRow', 'destinationId', 'reason']);
        $this->driver->update(['is_active' => false]);
        $component->call('scan', $this->pick->cage->cage_id)->assertForbidden();
    }

    public function test_pda_putaway_persists_history_using_existing_scan_workflow(): void
    {
        $cage = $this->pick->cage;
        $location = $cage->location;
        $cage->update(['status' => CageStatus::PENDING, 'location_id' => null, 'stack_position' => null]);
        $component = Livewire::test(Putaway::class)
            ->assertDontSeeHtml('class="pd-progress"')
            ->call('scan', $cage->cage_id)->assertSet('step', 'location')->assertSeeHtml('data-pda-form-open="true"')
            ->call('pickLocation', $location->id)->assertSet('step', 'confirm')
            ->assertSee('SELESAI');
        $this->assertEquals(CageStatus::PENDING, $cage->fresh()->status);
        $component->call('savePutaway')->assertSet('step', 'cage')->assertSeeHtml('data-pda-form-open="false"')->assertDontSeeHtml('aria-current="step"');
        $this->assertEquals(CageStatus::STORED, $cage->fresh()->status);
        Livewire::test(Putaway::class)->assertSee($cage->cage_id)->assertSee($location->kode);
    }

    public function test_pda_putaway_override_requires_reason_and_can_return_to_location_selection(): void
    {
        $cage = $this->pick->cage;
        $cage->location->update(['chamber' => '4', 'kode' => '4-03-05']);
        $cage->update(['status' => CageStatus::PENDING, 'location_id' => null, 'stack_position' => null]);
        $other = Location::create(['kode' => '5-01-01', 'chamber' => '5', 'baris' => '01', 'kolom' => 1, 'kapasitas' => 12]);
        $page = Livewire::test(Putaway::class)->call('scan', $cage->cage_id)
            ->call('setKamarFilter', '5')->call('pickLocation', $other->id)
            ->assertSet('step', 'confirm')->assertSee('Alasan perubahan lokasi')
            ->call('savePutaway')->assertSet('step', 'confirm')->assertSet('status', 'error')
            ->call('cancelReason')->assertSet('step', 'location');
        $this->assertEquals(CageStatus::PENDING, $cage->fresh()->status);
        $page->call('pickLocation', $other->id)->set('reason', 'lokasi_penuh')
            ->call('savePutaway')->assertSet('step', 'cage');
        $this->assertSame($other->id, $cage->fresh()->location_id);
    }

    public function test_pda_move_uses_room_row_column_and_preserves_stock(): void
    {
        $cage = $this->pick->cage;
        $this->pick->delete();
        $to = Location::create(['kode' => '5-02-03', 'chamber' => '5', 'baris' => '02', 'kolom' => 3, 'kapasitas' => 12]);
        Livewire::test(Move::class)->assertDontSeeHtml('class="pd-progress"')->call('scan', $cage->cage_id)->assertSeeHtml('data-pda-form-open="true"')
            ->assertSeeHtml('id="pda-move-room"')->assertSeeHtml('id="pda-move-row"')
            ->set('destinationRoom', '5')->set('destinationRow', '02')->set('destinationId', $cage->location_id)
            ->set('reason', 'Penataan lokasi PDA')->call('move')->assertHasErrors(['destinationId'])
            ->set('destinationId', $to->id)->call('move')->assertHasNoErrors()->assertSet('saved', true)->assertSeeHtml('data-pda-form-open="false"')->assertDontSeeHtml('aria-current="step"');
        $this->assertSame($to->id, $cage->fresh()->location_id);
        $this->assertSame(1, $cage->fresh()->stack_position);
        $this->assertSame(10, $cage->fresh()->jumlah_dus_sisa);
        $this->assertDatabaseHas('cage_location_movements', ['cage_id' => $cage->id, 'to_location_id' => $to->id]);
    }

    public function test_pda_move_selects_block_lane_and_depth_without_accepting_another_lane(): void
    {
        $cage = $this->pick->cage;
        $this->pick->delete();
        $front = Location::create(['chamber' => '5', 'block' => 'B', 'lane' => 1, 'depth' => 1, 'kapasitas' => 3]);
        $rear = Location::create(['chamber' => '5', 'block' => 'B', 'lane' => 1, 'depth' => 2, 'kapasitas' => 3]);
        $otherLane = Location::create(['chamber' => '5', 'block' => 'B', 'lane' => 2, 'depth' => 1, 'kapasitas' => 3]);
        Location::create(['kode' => '5-02-01', 'chamber' => '5', 'baris' => '02', 'kolom' => 1, 'kapasitas' => 3]);
        $page = Livewire::test(Move::class)->call('scan', $cage->cage_id)
            ->set('destinationRoom', '5')->assertSet('destinationLayout', 'block')->assertSee('Denah blok')->assertSee('Lokasi lama')
            ->set('destinationRow', 'B')->set('destinationLane', '1')->assertSee('Kedalaman 2 (belakang)')
            ->set('destinationId', $otherLane->id)->set('reason', 'Penataan lokasi blok PDA')
            ->call('move')->assertHasErrors(['destinationId']);
        $this->assertNotSame($otherLane->id, $cage->fresh()->location_id);
        $page->set('destinationId', $front->id)->set('destinationLane', '2')->assertSet('destinationId', null)
            ->set('destinationLane', '1')->set('destinationId', $rear->id)->call('move')->assertHasNoErrors()->assertSet('saved', true);
        $this->assertSame($rear->id, $cage->fresh()->location_id);
        $this->assertSame('100.00', $cage->fresh()->net_kg);
        $this->assertSame(10, $cage->fresh()->jumlah_dus_sisa);
    }

    public function test_pda_putaway_filters_block_and_lane_and_resets_them_when_room_changes(): void
    {
        Location::create(['chamber' => '5', 'block' => 'B', 'lane' => 1, 'depth' => 1, 'kapasitas' => 3]);
        $target = Location::create(['chamber' => '5', 'block' => 'B', 'lane' => 2, 'depth' => 1, 'kapasitas' => 3]);
        $page = Livewire::test(Putaway::class)->call('setKamarFilter', '5')->set('blockFilter', 'B')->set('laneFilter', '2');
        $this->assertSame([$target->id], $page->instance()->filteredLocations->modelKeys());
        $page->call('setKamarFilter', '4K')->assertSet('blockFilter', '')->assertSet('laneFilter', '');
        $this->assertSame([$this->pick->cage->location_id], $page->instance()->filteredLocations->modelKeys());
        $page->set('blockFilter', 'B')->set('laneFilter', '2')->call('restartPutaway')->assertSet('blockFilter', '')->assertSet('laneFilter', '');
    }

    public function test_cancelling_putaway_discards_only_the_form_and_allows_a_new_scan(): void
    {
        $cage = $this->pick->cage;
        $location = $cage->location;
        $cage->update(['status' => CageStatus::PENDING, 'location_id' => null, 'stack_position' => null,
            'planned_location_id' => $location->id, 'planned_location_code' => $location->kode]);
        $before = $cage->fresh()->getAttributes();
        Livewire::test(Putaway::class)->call('scan', $cage->cage_id)->assertSet('step', 'confirm')
            ->assertSee('Batalkan peletakan')->call('restartPutaway')
            ->assertSet('step', 'cage')->assertSet('scannedCageId', null)->assertSet('scannedLocationId', null)
            ->assertSeeHtml('data-pda-form-open="false"')->assertDontSee('Batalkan peletakan')
            ->call('scan', $cage->cage_id)->assertSet('step', 'confirm');
        $this->assertSame($before, $cage->fresh()->getAttributes());
        $this->assertDatabaseMissing('activity_logs', ['aksi' => 'putaway.scan', 'record_id' => $cage->id]);
    }

    public function test_cancelling_move_clears_form_errors_without_moving_stock(): void
    {
        $cage = $this->pick->cage;
        $this->pick->delete();
        $before = $cage->getAttributes();
        $page = Livewire::test(Move::class)->call('scan', $cage->cage_id)->assertSee('Batalkan pindah lokasi')
            ->set('destinationRoom', '4K')->set('destinationRow', '03')->set('reason', 'Alasan belum disimpan')
            ->call('move')->assertHasErrors(['destinationId'])
            ->call('cancelMove')->assertHasNoErrors()->assertSet('cageId', null)->assertSet('barcode', '')
            ->assertSet('destinationRoom', null)->assertSet('destinationRow', null)->assertSet('destinationId', null)
            ->assertSet('reason', '')->assertSet('saved', false)->assertSet('status', 'idle')->assertSet('message', null)
            ->assertSeeHtml('data-pda-form-open="false"')->assertDontSee('Batalkan pindah lokasi')
            ->call('scan', $cage->cage_id)->assertSet('cageId', $cage->id);
        $this->assertSame($before, $cage->fresh()->getAttributes());
        $this->assertDatabaseCount('cage_location_movements', 0);
        $this->driver->update(['is_active' => false]);
        $page->call('cancelMove')->assertForbidden();
    }

    private function claim(): array
    {
        return app(PdaPickService::class)->claim($this->pick, $this->driver, $this->device);
    }

    private function event(array $task, int $quantity = 10): array
    {
        return ['pick_id' => $this->pick->id, 'event_id' => (string) Str::uuid(), 'device_id' => $this->device, 'claim_token' => $task['claim_token'],
            'quantity' => $quantity, 'gross_remaining' => $quantity === 10 ? null : 70, 'occurred_at' => now()->toIso8601String()];
    }

    public function test_snapshot_includes_customer_name_for_cards_without_customer_contact_details(): void
    {
        $this->pick->cage->customer->update(['alamat' => 'Alamat khusus pengujian privasi', 'npwp' => '99.888.777.6-555.444', 'telp' => '021-555-0099']);
        $order = $this->pick->outboundOrder;
        $order->update(['tujuan' => 'Loading dock Jakarta']);
        $r = $this->getJson('/cold-storage/pda/api?device_id='.$this->device)->assertOk()->assertJsonPath('status', 'success');
        $r->assertJsonPath('data.tasks.0.code', 'PDA-0001')->assertJsonPath('data.locations.0.code', '4K-03-05')
            ->assertJsonPath('data.tasks.0.order_no', $order->no)
            ->assertJsonPath('data.tasks.0.destination', 'Loading dock Jakarta')
            ->assertJsonPath('data.tasks.0.customer', 'Customer rahasia');
        $this->assertNotEmpty($r->json('data.server_time'));
        $this->assertNotEmpty($r->json('data.csrf_token'));
        foreach (['Alamat khusus pengujian privasi', '99.888.777.6-555.444', '021-555-0099'] as $privateValue) {
            $this->assertStringNotContainsString($privateValue, $r->getContent());
        }
        $task = $this->claim();
        $this->assertSame($order->no, $task['order_no']);
        $this->assertSame('Loading dock Jakarta', $task['destination']);
        $this->assertSame('Customer rahasia', $task['customer']);
    }

    public function test_claim_is_durable_and_cannot_be_stolen_by_another_device_or_user(): void
    {
        $task = $this->claim();
        $this->assertSame($task['claim_token'], $this->claim()['claim_token']);
        $this->postJson('/cold-storage/pda/api/claim', ['device_id' => (string) Str::uuid(), 'pick_id' => $this->pick->id])->assertConflict();
        $this->actingAs(User::factory()->create(['role' => 'forklift_driver']));
        $this->postJson('/cold-storage/pda/api/claim', ['device_id' => $this->device, 'pick_id' => $this->pick->id])->assertStatus(422);
        $this->assertSame($this->device, $this->pick->fresh()->pda_device_id);
    }

    public function test_claim_owner_name_is_visible_without_exposing_the_claim_token(): void
    {
        $this->getJson('/cold-storage/pda/api?device_id='.$this->device)
            ->assertOk()->assertJsonPath('data.tasks.0.claimed_by_name', null);
        $task = $this->claim();
        $this->assertSame($this->driver->name, $task['claimed_by_name']);
        $otherDevice = (string) Str::uuid();
        $this->getJson('/cold-storage/pda/api?device_id='.$otherDevice)->assertConflict()->assertJsonMissingPath('data.tasks');
        foreach ([User::factory()->create(['role' => 'forklift_driver'])] as $operator) {
            $this->actingAs($operator);
            $response = $this->getJson('/cold-storage/pda/api?device_id='.$otherDevice)
                ->assertOk()->assertJsonPath('data.tasks.0.claimed_by_name', $this->driver->name)
                ->assertJsonPath('data.tasks.0.claimed', true)
                ->assertJsonPath('data.tasks.0.own', false)
                ->assertJsonPath('data.tasks.0.claim_token', null);
            $this->assertStringNotContainsString($task['claim_token'], $response->getContent());
            $this->postJson('/cold-storage/pda/api/claim', ['device_id' => $otherDevice, 'pick_id' => $this->pick->id])
                ->assertStatus(422)->assertJsonPath('message', 'Tugas sedang dipegang '.$this->driver->name.'.');
        }
        $this->assertSame($this->device, $this->pick->fresh()->pda_device_id);
    }

    public function test_existing_online_scan_cannot_bypass_a_pda_claim(): void
    {
        $this->claim();
        $this->expectExceptionMessage('pick-claimed');
        app(PartialPickService::class)->execute($this->pick, 10, null, $this->driver);
    }

    public function test_retries_with_same_event_return_same_receipt_without_reducing_twice(): void
    {
        $event = $this->event($this->claim());
        $first = $this->postJson('/cold-storage/pda/api/sync', $event)->assertOk()->json('data');
        $again = $this->postJson('/cold-storage/pda/api/sync', $event)->assertOk()->json('data');
        $this->assertSame($first, $again);
        $this->assertSame(1, StockMovement::where('tipe', 'OUT')->count());
        $this->assertSame(0, $this->pick->cage->fresh()->jumlah_dus_sisa);
        $this->assertSame(CageStatus::PICKED, $this->pick->cage->fresh()->status);
        $this->assertNotNull($this->pick->fresh()->pda_recorded_at);
        $this->assertNull($this->pick->fresh()->gateout_at);
        $this->postJson('/cold-storage/pda/api/sync', [...$event, 'quantity' => 9])->assertStatus(422);
    }

    public function test_offline_occurrence_time_is_separate_from_sync_time_and_partial_stock_preserved(): void
    {
        $event = $this->event($this->claim(), 5);
        $date = $this->pick->cage->tgl_masuk->toDateString();
        $this->travel(20)->minutes();
        $this->postJson('/cold-storage/pda/api/sync', $event)->assertOk();
        $p = $this->pick->fresh();
        $c = $p->cage;
        $this->assertEquals(1200, $p->picked_at->diffInSeconds($p->pda_recorded_at));
        $this->assertSame(5, $c->jumlah_dus_sisa);
        $this->assertSame('50.00', $c->net_kg);
        $this->assertSame($date, $c->tgl_masuk->toDateString());
    }

    public function test_future_time_and_time_before_claim_are_rejected_without_mutation(): void
    {
        $event = $this->event($this->claim());
        foreach ([now()->addMinutes(10), now()->subMinutes(1)] as $time) {
            $this->postJson('/cold-storage/pda/api/sync', [...$event, 'occurred_at' => $time->toIso8601String()])->assertStatus(422);
        }
        $this->assertSame(0, StockMovement::count());
    }

    public function test_sync_after_midnight_checks_expiry_at_actual_pick_time(): void
    {
        $this->travelTo(now()->endOfDay()->subMinutes(9)->startOfSecond());
        $this->driver->forceFill(['pda_last_active_at' => now()])->save();
        $this->pick->cage->update(['expiry_date' => today()]);
        $event = $this->event($this->claim());
        $this->travel(20)->minutes();
        $this->postJson('/cold-storage/pda/api/sync', $event)->assertOk();
        $this->assertSame(1, StockMovement::count());
    }

    public function test_late_offline_pick_is_listed_for_review_without_overwriting_another_pdas_result(): void
    {
        $firstClaim = $this->claim();
        $late = $this->event($firstClaim);
        app(PdaPickService::class)->release($this->pick, User::factory()->supervisor()->create(), 'Tugas dialihkan setelah kondisi fisik diperiksa');

        $other = User::factory()->forkliftDriver()->create();
        $device = (string) Str::uuid();
        $this->actingAs($other);
        $claim = $this->postJson('/cold-storage/pda/api/claim', ['pick_id' => $this->pick->id, 'device_id' => $device])->assertOk()->json('data');
        $accepted = array_replace($this->event($claim), ['device_id' => $device]);
        $receipt = $this->postJson('/cold-storage/pda/api/sync', $accepted)->assertOk()->json('data');
        $before = $this->pick->fresh()->getAttributes();

        $this->actingAs($this->driver);
        $this->postJson('/cold-storage/pda/api/sync', [...$late, 'event_id' => 'invalid'])->assertUnprocessable()
            ->assertJsonMissingPath('data.reconciliation_required');
        $this->assertDatabaseMissing('activity_logs', ['aksi' => 'pda.sync_conflict']);
        $this->postJson('/cold-storage/pda/api/sync', $late)->assertUnprocessable()
            ->assertJsonPath('data.reconciliation_required', true);
        $this->postJson('/cold-storage/pda/api/sync', $late)->assertUnprocessable();
        $entry = ActivityLog::where('aksi', 'pda.sync_conflict')->sole();
        $this->assertSame($late['event_id'], $entry->metadata['event_id']);
        $this->assertSame($this->pick->outboundOrder->no, $entry->metadata['order']);
        $this->assertSame($this->driver->id, $entry->user_id);
        $this->assertSame($before, $this->pick->fresh()->getAttributes());
        $this->assertSame(1, StockMovement::where('tipe', 'OUT')->count());
        $this->assertSame(0, $this->pick->cage->fresh()->jumlah_dus_sisa);
        $this->actingAs($other)->postJson('/cold-storage/pda/api/sync', $accepted)->assertOk()->assertJsonPath('data', $receipt);
    }

    public function test_stale_cage_snapshot_is_rejected_without_discarding_server_claim(): void
    {
        $event = $this->event($this->claim());
        $this->pick->cage->update(['net_kg' => 90]);
        $this->postJson('/cold-storage/pda/api/sync', $event)->assertStatus(422)->assertJsonPath('status', 'error');
        $this->assertNull($this->pick->fresh()->picked_at);
        $this->assertSame(0, StockMovement::count());
    }

    public function test_supervisor_release_fences_old_offline_events_and_requires_reason(): void
    {
        $event = $this->event($this->claim());
        $this->postJson('/cold-storage/pda/api/release', ['device_id' => $this->device, 'pick_id' => $this->pick->id, 'reason' => 'PDA rusak'])->assertForbidden();
        $this->actingAs(User::factory()->supervisor()->create());
        $this->postJson('/cold-storage/pda/api/release', ['device_id' => $this->device, 'pick_id' => $this->pick->id, 'reason' => 'PDA rusak'])->assertOk();
        $this->assertSame('PDA rusak', $this->pick->fresh()->pda_release_reason);
        $this->actingAs($this->driver);
        $this->claim();
        $this->postJson('/cold-storage/pda/api/sync', $event)->assertStatus(422);
    }

    public function test_reconciliation_release_preserves_receipt_and_never_deducts_twice(): void
    {
        $event = $this->event($this->claim());
        $receipt = $this->postJson('/cold-storage/pda/api/sync', $event)->assertOk()->json('data');
        $before = $this->pick->cage->fresh()->getAttributes();
        $movements = StockMovement::count();
        $supervisor = User::factory()->supervisor()->create();
        app(PdaPickService::class)->release($this->pick->fresh(), $supervisor, 'Selesai, rekonsiliasi oleh Admin');
        $this->assertNull($this->pick->fresh()->pda_device_id);
        $this->assertNotNull($this->pick->fresh()->picked_at);
        $this->assertNull($this->pick->fresh()->gateout_at);
        $this->postJson('/cold-storage/pda/api/sync', $event)->assertOk()->assertJsonPath('data', $receipt);
        $this->assertSame($before, $this->pick->cage->fresh()->getAttributes());
        $this->assertSame($movements, StockMovement::count());
    }

    public function test_reconciliation_does_not_bind_old_device_or_block_clean_logout(): void
    {
        $this->postJson('/cold-storage/pda/api/sync', $this->event($this->claim()))->assertOk();
        $before = $this->pick->fresh()->getAttributes();
        $this->postJson('/cold-storage/pda/api/handover', ['device_id' => $this->device, 'queue_empty' => true])
            ->assertOk()->assertJsonPath('data.pda_released', true);
        $this->assertNull(app(PdaDeviceService::class)->activeDevice($this->driver->fresh()));
        $this->assertSame($before, $this->pick->fresh()->getAttributes());
    }

    public function test_weighed_zoned_pick_still_blocks_replacement_until_loading(): void
    {
        $this->claim();
        $this->pick->outboundOrder->update(['zoned_workflow' => true]);
        $this->pick->update(['picked_at' => now(), 'admin_weighed_at' => now()]);
        $this->postJson('/cold-storage/pda/api/handover', ['device_id' => $this->device, 'queue_empty' => true])
            ->assertOk()->assertJsonPath('data.pda_retained', true);
        $this->assertSame($this->device, $this->driver->fresh()->pda_device_id);
    }

    public function test_fifo_regeneration_cannot_delete_claimed_tasks(): void
    {
        $this->claim();
        $this->expectException(ValidationException::class);
        app(FifoService::class)->generatePickList($this->pick->outboundOrder);
    }

    public function test_security_role_and_guest_cannot_access_private_snapshot(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'gate_security']));
        $this->getJson('/cold-storage/pda/api?device_id='.$this->device)->assertForbidden();
        auth()->guard('web')->logout();
        $this->getJson('/cold-storage/pda/api?device_id='.$this->device)->assertUnauthorized();
    }

    public function test_worker_only_precaches_pda_shell_and_versioned_assets(): void
    {
        $r = $this->get('/cold-storage/pda/sw.js')->assertOk();
        $this->assertStringContainsString('/cold-storage/pda/', $r->getContent());
        $this->assertStringNotContainsString('Customer rahasia', $r->getContent());
        $this->followingRedirects()->get('/cold-storage/pda/workspace')->assertOk()->assertSee('Forklift Workspace')->assertSee('data-forklift="true"', false)->assertDontSee('Customer rahasia');
    }

    public function test_legacy_workspace_returns_each_role_to_its_own_page(): void
    {
        $this->followingRedirects()->get(route('pda.workspace'))->assertOk()->assertSee('Siap ambil tugas?')
            ->assertSee('data-pda-pane="queue"', false)->assertSee('pd-map-saved')
            ->assertDontSee('PDA-0001')->assertDontSee('Customer rahasia')->assertDontSee('Mode PDA / Offline');
        $this->followRedirects = false;
        foreach ([User::factory()->admin()->create(), User::factory()->supervisor()->create()] as $user) {
            $this->actingAs($user)->get(route('pda.workspace'))
                ->assertRedirect(RoomMap::getUrl(panel: 'admin'));
        }
        $this->actingAs(User::factory()->gateSecurity()->create())->get(route('pda.workspace'))
            ->assertRedirect(ScanGateOut::getUrl(panel: 'admin'));
        $this->getJson('/cold-storage/pda/api?device_id='.$this->device)->assertForbidden();
    }

    public function test_worker_is_javascript_and_includes_assets_needed_for_offline_forklift_ui(): void
    {
        $response = $this->get('/cold-storage/pda/sw.js')->assertOk();
        $response->assertDontSee('<!doctype', false)->assertDontSee('@vite', false)
            ->assertSee('login-background.webp', false)->assertSee('logo-pt-kent-128.webp', false);
    }
}
