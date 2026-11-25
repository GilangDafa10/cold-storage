<?php

namespace Tests\Feature;

use App\CageStatus;
use App\Filament\Pages\ScanPutaway;
use App\Filament\Resources\CageResource;
use App\Filament\Resources\CageResource\Pages\ListCages;
use App\Livewire\RecordDrawer;
use App\Models\Cage;
use App\Models\CageAsset;
use App\Models\Customer;
use App\Models\InboundOrder;
use App\Models\Location;
use App\Models\PalletType;
use App\Models\Product;
use App\Models\StockMovement;
use App\Models\User;
use App\Services\AdminDockService;
use App\Services\FifoService;
use App\Services\FloorLocationService;
use App\Services\GateOutService;
use App\Services\OutboundDispatchService;
use App\Services\PdaDeviceService;
use App\Services\PdaPickService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\TestCase;

class ZonedForkliftTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $room;

    private User $dock;

    private Cage $cage;

    private Location $location;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(now()->startOfSecond());
        $this->admin = User::factory()->admin()->create();
        $this->room = User::factory()->forkliftDriver()->create(['forklift_zone' => 'room']);
        $this->dock = User::factory()->forkliftDriver()->create(['forklift_zone' => 'dock']);
        $this->actingAs($this->admin);
        $customer = Customer::create(['kode' => 'ZONE', 'nama' => 'PT Zona', 'fifo_mode' => 'strict']);
        $product = Product::create(['customer_id' => $customer->id, 'kode' => 'SKU-Z', 'deskripsi' => 'Produk zona', 'uom' => 'dus']);
        $pallet = PalletType::create(['nama' => 'Palet zona', 'tare_kg' => 20]);
        $asset = CageAsset::create(['kode' => 'Z-1001', 'barcode' => 'Z-1001', 'pallet_type_id' => $pallet->id]);
        $in = InboundOrder::create(['customer_id' => $customer->id, 'tanggal' => today()]);
        $this->location = Location::create(['kode' => '1-01-01', 'chamber' => '1', 'baris' => '01', 'kolom' => 1, 'kapasitas' => 10]);
        $this->cage = Cage::create(['cage_asset_id' => $asset->id, 'pallet_type_id' => $pallet->id, 'customer_id' => $customer->id, 'product_id' => $product->id,
            'inbound_id' => $in->id, 'gross_kg' => 420, 'tare_kg' => 20, 'net_kg' => 400, 'jumlah_dus_awal' => 40, 'jumlah_dus_sisa' => 40, 'lot_no' => 'ZONE',
            'tgl_masuk' => today()->subDays(2), 'status' => CageStatus::STORED, 'stock_status' => 'Normal', 'location_id' => $this->location->id, 'stack_position' => 1, 'placed_at' => now()]);
    }

    private function order(int $quantity = 40)
    {
        return app(OutboundDispatchService::class)->save(null, ['customer_id' => $this->cage->customer_id,
            'lines' => [['product_id' => $this->cage->product_id, 'qty_diminta' => $quantity, 'uom' => 'dus']]], $this->admin, (string) Str::uuid());
    }

    private function scan($pick, User $user, string $device): array
    {
        $service = app(PdaPickService::class);
        $task = $service->claim($pick, $user, $device);
        $event = ['event_id' => (string) Str::uuid(), 'device_id' => $device, 'claim_token' => $task['claim_token'],
            'operation' => $task['finalization'], 'barcode' => $task['scan_code'], 'quantity' => $task['planned'], 'unit' => $task['unit'],
            'gross_remaining' => null, 'occurred_at' => now()->toISOString()];

        return [$service->synchronize($pick, $user, $event), $event];
    }

    public function test_cage_detail_tracks_partial_weighing_and_return_to_storage(): void
    {
        $this->withoutVite();
        $url = CageResource::getUrl('view', ['record' => $this->cage, 'fullPage' => 1]);
        $pick = $this->order(8)->picks()->sole();
        $this->get($url)->assertOk()->assertSee('Z-1001 · Tersimpan')->assertSee('data-location-code="'.$this->location->kode.'"', false);

        $this->scan($pick, $this->room, (string) Str::uuid());
        $this->get($url)->assertOk()->assertSee('Z-1001 · Menunggu timbang Admin')->assertSee('Area transit')
            ->assertDontSee('Lokasi belum tersedia')->assertDontSee('Cage tersimpan di gudang');
        $list = Livewire::test(ListCages::class)->searchTable('Z-1001')->assertCanSeeTableRecords([$this->cage])
            ->assertSee('Menunggu timbang Admin')->assertSee('Area transit');
        $list->mountTableAction('view', $this->cage)->assertTableActionMounted('view')
            ->assertSeeInOrder(['Identitas', 'Menunggu timbang Admin', 'Lokasi Tercatat', 'Area transit'])
            ->assertDontSee('Lokasi belum tersedia');
        Livewire::actingAs($this->room)->test(RecordDrawer::class)->call('open', 'cage', $this->cage->id)
            ->assertActionMounted('details')->assertSee('Menunggu timbang Admin')->assertSee('Area transit')
            ->assertDontSee('Jenis Tarif')->assertDontSee('Baris tagihan');
        $this->actingAs($this->admin);
        $this->assertSame(CageStatus::STORED, $this->cage->fresh()->status);
        $this->assertSame(40, $this->cage->fresh()->jumlah_dus_sisa);
        $this->assertSame(0, StockMovement::where('tipe', 'OUT')->count());

        app(AdminDockService::class)->weigh($pick->fresh(), 8, 340, $this->cage->barcode, null, $this->admin);
        $this->get($url)->assertOk()->assertSee('Z-1001 · Menunggu peletakan kembali')->assertSee('Area transit')
            ->assertDontSee('Menunggu timbang Admin')->assertDontSee('Lokasi belum tersedia');
        app(FloorLocationService::class)->place($this->cage->id, $this->location->id, $this->admin);
        $this->get($url)->assertOk()->assertSee('Z-1001 · Sebagian Diambil')->assertSee('data-location-code="'.$this->location->kode.'"', false)
            ->assertDontSee('Menunggu peletakan kembali')->assertDontSee('Area transit');
        $this->assertSame(32, $this->cage->fresh()->jumlah_dus_sisa);
        $this->assertSame(1, StockMovement::where('tipe', 'OUT')->count());
    }

    public function test_cage_detail_shows_transit_for_a_full_pick_until_it_leaves(): void
    {
        $this->withoutVite();
        $url = CageResource::getUrl('view', ['record' => $this->cage, 'fullPage' => 1]);
        $pick = $this->order()->picks()->sole();
        $this->scan($pick, $this->room, (string) Str::uuid());
        $this->get($url)->assertOk()->assertSee('Z-1001 · Di transit')->assertSee('Area transit')
            ->assertDontSee('Menunggu timbang Admin')->assertDontSee('Lokasi belum tersedia');
        $this->assertSame(0, StockMovement::where('tipe', 'OUT')->count());

        $this->scan($pick->fresh(), $this->dock, (string) Str::uuid());
        $this->get($url)->assertOk()->assertSee('Z-1001 · Keluar')->assertDontSee('Area transit')->assertDontSee('Menunggu timbang Admin');
        $this->assertSame(CageStatus::OUT, $this->cage->fresh()->status);
        $this->assertSame(1, StockMovement::where('tipe', 'OUT')->count());
    }

    public function test_room_then_dock_scans_deduct_stock_once_and_preserve_both_receipts(): void
    {
        $order = $this->order();
        $pick = $order->picks()->sole();
        $service = app(PdaPickService::class);
        $this->assertTrue($order->zoned_workflow);
        $this->assertCount(1, $service->snapshot($this->room, (string) Str::uuid())['tasks']);
        $this->assertSame('PT Zona', $service->task($pick, $this->room, (string) Str::uuid())['customer']);
        $this->assertCount(0, $service->snapshot($this->dock, (string) Str::uuid())['tasks']);
        [$roomReceipt,$roomEvent] = $this->scan($pick, $this->room, (string) Str::uuid());
        $this->assertNull($pick->fresh()->picked_at);
        $this->assertNull($this->cage->fresh()->location_id);
        $this->assertSame('400.00', $this->cage->fresh()->net_kg);
        $this->assertSame(0, StockMovement::where('tipe', 'OUT')->count());
        $this->assertCount(0, $service->snapshot($this->room, (string) Str::uuid())['tasks']);
        $this->assertCount(1, $service->snapshot($this->dock, (string) Str::uuid())['tasks']);
        [$dockReceipt,$dockEvent] = $this->scan($pick->fresh(), $this->dock, (string) Str::uuid());
        $this->assertNotNull($dockReceipt['gateout_at']);
        $this->assertSame(CageStatus::OUT, $this->cage->fresh()->status);
        $this->assertSame(1, StockMovement::where('tipe', 'OUT')->count());
        $this->assertSame($roomReceipt, $service->synchronize($pick->fresh(), $this->room, $roomEvent));
        $this->assertSame($dockReceipt, $service->synchronize($pick->fresh(), $this->dock, $dockEvent));
    }

    public function test_room_pda_brings_an_unstarted_legacy_partial_to_transit_without_weighing(): void
    {
        $order = $this->order(8);
        $order->update(['dock_finalization' => false, 'zoned_workflow' => false]);
        $pick = $order->picks()->sole();
        $device = (string) Str::uuid();
        $service = app(PdaPickService::class);

        $tasks = $this->actingAs($this->room)->getJson('/cold-storage/pda/api?device_id='.$device)
            ->assertOk()->assertJsonPath('data.tasks.0.finalization', 'room_prepare')
            ->assertJsonPath('data.tasks.0.zoned', true)->json('data.tasks');
        $this->assertSame($pick->id, $tasks[0]['id']);
        $this->assertFalse($order->fresh()->zoned_workflow);

        $claim = $this->postJson('/cold-storage/pda/api/claim', ['device_id' => $device, 'pick_id' => $pick->id])
            ->assertOk()->assertJsonPath('data.finalization', 'room_prepare')->json('data');
        $event = ['pick_id' => $pick->id, 'event_id' => (string) Str::uuid(), 'device_id' => $device, 'claim_token' => $claim['claim_token'],
            'operation' => 'room_prepare', 'barcode' => $this->cage->barcode, 'quantity' => 8, 'unit' => 'dus', 'occurred_at' => now()->toISOString()];
        $this->postJson('/cold-storage/pda/api/sync', $event + ['gross_remaining' => 340])->assertUnprocessable();
        $this->assertNull($this->cage->fresh()->in_transit_at);
        $receipt = $this->postJson('/cold-storage/pda/api/sync', $event)->assertOk()
            ->assertJsonPath('data.finalization', 'room_prepare')->assertJsonPath('data.picked_at', null)->json('data');
        $this->assertNotNull($receipt['room_prepared_at']);
        $this->postJson('/cold-storage/pda/api/sync', $event)->assertOk()->assertJsonPath('data.room_prepared_at', $receipt['room_prepared_at']);
        $this->assertNotNull($this->cage->fresh()->in_transit_at);
        $this->assertSame(40, $this->cage->fresh()->jumlah_dus_sisa);
        $this->assertSame('400.00', $this->cage->fresh()->net_kg);
        $this->assertSame(0, StockMovement::where('tipe', 'OUT')->count());
        $this->assertSame('Menunggu timbang Admin', $pick->fresh()->workflowLabel());
        $this->assertTrue($order->fresh()->dock_finalization);
        $this->assertSame($pick->id, $order->picks()->sole()->id);
        $this->assertSame([], $service->snapshot($this->room, $device)['tasks']);

        $weighed = app(AdminDockService::class)->weigh($pick->fresh(), 8, 340, $this->cage->barcode, null, $this->admin);
        $this->assertNotNull($weighed->admin_weighed_at);
        $this->assertSame('320.00', $this->cage->fresh()->net_kg);
        $this->assertNotNull($this->cage->fresh()->return_pending_at);
        $this->assertSame(1, StockMovement::where('tipe', 'OUT')->count());
    }

    public function test_existing_legacy_claim_and_offline_receipt_are_preserved_during_room_handoff(): void
    {
        $order = $this->order(8);
        $order->update(['dock_finalization' => false, 'zoned_workflow' => false]);
        $pick = $order->picks()->sole();
        $driver = User::factory()->forkliftDriver()->create();
        $device = (string) Str::uuid();
        $service = app(PdaPickService::class);
        $before = $service->claim($pick, $driver, $device);
        $this->assertSame('pick_only', $before['finalization']);
        $roomTask = $service->snapshot($this->room, (string) Str::uuid())['tasks'][0];
        $this->assertNotNull($roomTask['block_reason']);
        try {
            $service->claim($pick->fresh(), $this->room, (string) Str::uuid());
            $this->fail('The room operator must not replace a legacy claim.');
        } catch (ValidationException $error) {
            $this->assertStringContainsString('Supervisor', $error->validator->errors()->first());
        }
        $this->assertSame($before['claim_token'], $pick->fresh()->pda_claim_token);
        $this->assertFalse($order->fresh()->zoned_workflow);
        $event = ['event_id' => (string) Str::uuid(), 'device_id' => $device, 'claim_token' => $before['claim_token'],
            'quantity' => 8, 'gross_remaining' => 340, 'occurred_at' => now()->toISOString()];
        $receipt = $service->synchronize($pick->fresh(), $driver, $event);
        $this->assertSame($receipt, $service->synchronize($pick->fresh(), $driver, $event));
        $this->assertSame('pick_only', $receipt['finalization']);
        $this->assertSame(1, StockMovement::where('tipe', 'OUT')->count());
    }

    public function test_remaining_legacy_pick_uses_room_handoff_after_reconciliation_and_preserves_the_old_receipt(): void
    {
        $order = $this->order(12);
        $order->update(['dock_finalization' => false, 'zoned_workflow' => false]);
        $previous = $order->picks()->sole();
        $previous->update(['dus_rencana' => 8]);
        $remaining = $order->picks()->create([
            'outbound_line_id' => $previous->outbound_line_id, 'cage_id' => $this->cage->id, 'dus_rencana' => 4,
        ]);
        $this->actingAs($this->admin);
        $device = (string) Str::uuid();
        $claim = $this->postJson('/cold-storage/pda/api/claim', ['pick_id' => $previous->id, 'device_id' => $device])
            ->assertOk()->json('data');
        $event = ['pick_id' => $previous->id, 'event_id' => (string) Str::uuid(), 'device_id' => $device, 'claim_token' => $claim['claim_token'],
            'quantity' => 8, 'gross_remaining' => 340, 'occurred_at' => now()->toISOString()];
        $this->postJson('/cold-storage/pda/api/sync', $event)->assertOk();
        $service = app(PdaPickService::class);
        $roomDevice = (string) Str::uuid();
        $this->assertStringContainsString('Supervisor', $service->snapshot($this->room, $roomDevice)['tasks'][0]['block_reason']);
        app(GateOutService::class)->execute($this->cage->barcode, $this->admin, reason: 'Rekonsiliasi tugas lama', pickId: $previous->id);
        $receipt = $this->postJson('/cold-storage/pda/api/sync', $event)->assertOk()->json('data');
        $this->assertNull($service->snapshot($this->room, $roomDevice)['tasks'][0]['block_reason']);
        $this->assertSame('room_prepare', $service->claim($remaining->fresh(), $this->room, $roomDevice)['finalization']);
        $this->assertTrue($order->fresh()->zoned_workflow);
        $this->assertSame($receipt, $this->postJson('/cold-storage/pda/api/sync', $event)->assertOk()->json('data'));
        $this->postJson('/cold-storage/pda/api/sync', [...$event, 'gross_remaining' => 330])->assertUnprocessable();
        $this->assertSame(1, StockMovement::where('tipe', 'OUT')->count());
    }

    public function test_wrong_zone_cannot_claim_or_bypass_api(): void
    {
        $pick = $this->order()->picks()->sole();
        $this->actingAs($this->dock)->postJson(url('cold-storage/pda/api/claim'), ['pick_id' => $pick->id, 'device_id' => (string) Str::uuid()])->assertForbidden();
        $this->assertNull($pick->fresh()->pda_device_id);
        $this->get(route('pda.menu', 'putaway'))->assertForbidden();
    }

    public function test_partial_waits_for_admin_then_dock_scans_order_without_second_deduction(): void
    {
        $order = $this->order(8);
        $pick = $order->picks()->sole();
        $this->scan($pick, $this->room, (string) Str::uuid());
        $task = app(PdaPickService::class)->snapshot($this->dock, (string) Str::uuid())['tasks'][0];
        $this->assertStringContainsString('Admin', $task['block_reason']);
        app(AdminDockService::class)->weigh($pick->fresh(), 8, 340, $this->cage->barcode, null, $this->admin);
        app(FloorLocationService::class)->place($this->cage->id, $this->location->id, $this->admin);
        [$receipt] = $this->scan($pick->fresh(), $this->dock, (string) Str::uuid());
        $this->assertNotNull($receipt['gateout_at']);
        $this->assertSame(32, $this->cage->fresh()->jumlah_dus_sisa);
        $this->assertSame(1, StockMovement::where('tipe', 'OUT')->count());
    }

    public function test_return_after_partial_pick_reserves_the_available_rear_before_the_original_front(): void
    {
        $front = Location::create(['chamber' => '1', 'block' => 'A', 'lane' => 1, 'depth' => 1]);
        $rear = Location::create(['chamber' => '1', 'block' => 'A', 'lane' => 1, 'depth' => 2]);
        $this->location->update(['status' => 'blocked']);
        $this->cage->update(['location_id' => $front->id]);
        $pick = $this->order(8)->picks()->sole();
        $this->scan($pick, $this->room, (string) Str::uuid());
        app(AdminDockService::class)->weigh($pick->fresh(), 8, 340, $this->cage->barcode, null, $this->admin);
        $this->assertSame($front->kode, $pick->fresh()->source_location_code);
        $this->assertSame($rear->id, $this->cage->fresh()->planned_location_id);
        app(FloorLocationService::class)->place($this->cage->id, $rear->id, $this->admin);
        $this->assertSame($rear->id, $this->cage->fresh()->location_id);
    }

    public function test_room_scan_does_not_allow_wrong_barcode_or_wrong_quantity(): void
    {
        $pick = $this->order()->picks()->sole();
        $device = (string) Str::uuid();
        $task = app(PdaPickService::class)->claim($pick, $this->room, $device);
        $this->expectException(ValidationException::class);
        app(PdaPickService::class)->synchronize($pick, $this->room, ['event_id' => (string) Str::uuid(), 'device_id' => $device, 'claim_token' => $task['claim_token'],
            'operation' => 'room_prepare', 'barcode' => 'WRONG', 'quantity' => 40, 'unit' => 'dus', 'occurred_at' => now()->toISOString()]);
    }

    public function test_one_tap_putaway_claims_queue_and_blocks_other_operator(): void
    {
        $this->cage->update(['status' => CageStatus::PENDING, 'location_id' => null, 'planned_location_id' => $this->location->id, 'planned_location_code' => $this->location->kode]);
        $this->actingAs($this->room);
        $device = (string) Str::uuid();
        app(PdaDeviceService::class)->run($this->room, $device, fn () => null);
        $page = Livewire::test(ScanPutaway::class)->assertSet('step', 'cage')->call('claimNext')->assertSet('step', 'confirm');
        $this->assertSame($this->room->id, $this->cage->fresh()->putaway_user_id);
        $other = User::factory()->forkliftDriver()->create(['forklift_zone' => 'room']);
        $this->actingAs($other);
        app(PdaDeviceService::class)->run($other, (string) Str::uuid(), fn () => null);
        Livewire::test(ScanPutaway::class)->call('selectCage', $this->cage->cage_id)->assertSet('status', 'error');
        $this->actingAs($this->room);
        app(PdaDeviceService::class)->run($this->room, $device, fn () => null);
        $page->call('finishSuggested', $this->cage->cage_id);
        $this->assertSame(CageStatus::STORED, $this->cage->fresh()->status);
        $this->assertNull($this->cage->fresh()->putaway_claim_token);
    }

    public function test_prepared_cage_cannot_be_regenerated_or_reassigned(): void
    {
        $order = $this->order();
        $pick = $order->picks()->sole();
        $this->scan($pick, $this->room, (string) Str::uuid());
        $this->assertTrue($order->hasConfirmedPicks());
        $this->expectException(ValidationException::class);
        app(FifoService::class)->generatePickList($order);
    }

    public function test_same_cage_cannot_be_claimed_by_two_room_tasks(): void
    {
        $first = $this->order(8)->picks()->sole();
        $second = $this->order(5)->picks()->sole();
        app(PdaPickService::class)->claim($first, $this->room, (string) Str::uuid());
        $other = User::factory()->forkliftDriver()->create(['forklift_zone' => 'room']);
        $this->expectException(ValidationException::class);
        app(PdaPickService::class)->claim($second, $other, (string) Str::uuid());
    }

    public function test_zone_change_is_rejected_while_a_task_is_claimed(): void
    {
        $pick = $this->order()->picks()->sole();
        app(PdaPickService::class)->claim($pick, $this->room, (string) Str::uuid());
        $this->expectException(ValidationException::class);
        $this->room->update(['forklift_zone' => 'dock']);
    }

    public function test_weighed_dock_issue_can_be_resolved_and_loaded(): void
    {
        $order = $this->order(8);
        $pick = $order->picks()->sole();
        $this->scan($pick, $this->room, (string) Str::uuid());
        app(AdminDockService::class)->weigh($pick->fresh(), 8, 340, $this->cage->barcode, null, $this->admin);
        $device = (string) Str::uuid();
        $task = app(PdaPickService::class)->claim($pick->fresh(), $this->dock, $device);
        app(PdaPickService::class)->report($pick->fresh(), $this->dock, [
            'event_id' => (string) Str::uuid(), 'device_id' => $device, 'claim_token' => $task['claim_token'],
            'reason' => 'Truk belum siap dimuat', 'occurred_at' => now()->toISOString()]);
        app(PdaPickService::class)->resolveIssue($pick->fresh(), $this->admin, 'Truk sudah siap untuk dimuat');
        [$receipt] = $this->scan($pick->fresh(), $this->dock, $device);
        $this->assertNotNull($receipt['gateout_at']);
    }

    #[\PHPUnit\Framework\Attributes\TestWith([1])]
    #[\PHPUnit\Framework\Attributes\TestWith([null])]
    public function test_room_can_prepare_an_allocated_blocker_before_the_required_cage_on_the_same_order(?int $column): void
    {
        $this->location->update(['kolom' => $column]);
        $this->cage->update(['tgl_masuk' => today()->subDays(32), 'placed_at' => now()->subDays(32)]);
        $asset = CageAsset::create(['kode' => 'Z-1002', 'barcode' => 'Z-1002', 'pallet_type_id' => $this->cage->pallet_type_id]);
        $top = $this->cage->replicate()->fill([
            'cage_asset_id' => $asset->id, 'stack_position' => 2,
            'tgl_masuk' => today()->subDays(31), 'placed_at' => now()->subDays(31),
        ]);
        $top->save();
        $order = $this->order(80);
        $bottomPick = $order->picks()->where('cage_id', $this->cage->id)->sole();
        $topPick = $order->picks()->where('cage_id', $top->id)->sole();
        $this->assertTrue($bottomPick->fifo_buried_required);
        $device = (string) Str::uuid();
        $tasks = fn () => collect(app(PdaPickService::class)->snapshot($this->room, $device)['tasks'])->keyBy('id');
        $this->assertNotNull($tasks()[$bottomPick->id]['block_reason']);
        $this->assertNull($tasks()[$topPick->id]['block_reason']);

        $this->scan($topPick, $this->room, $device);
        $this->assertNull($tasks()[$bottomPick->id]['block_reason']);
        $this->assertTrue($bottomPick->fresh()->fifo_buried_required);
        $this->scan($bottomPick, $this->room, $device);
        $this->assertSame(0, StockMovement::where('tipe', 'OUT')->count());
        $dockDevice = (string) Str::uuid();
        $this->scan($bottomPick->fresh(), $this->dock, $dockDevice);
        $this->scan($topPick->fresh(), $this->dock, $dockDevice);
        $this->assertSame(2, $order->picks()->whereNotNull('gateout_at')->count());
        $this->assertSame(80, (int) StockMovement::where('tipe', 'OUT')->sum('dus'));
    }

    public function test_buried_fifo_order_can_be_created_and_shows_relocation_steps(): void
    {
        $this->cage->update(['tgl_masuk' => today()->subDays(5)]);
        $blockers = [];
        foreach ([2 => 'Z-1002', 3 => 'Z-1003'] as $level => $code) {
            $asset = CageAsset::create(['kode' => $code, 'barcode' => $code, 'pallet_type_id' => $this->cage->pallet_type_id]);
            $blocker = $this->cage->replicate()->fill(['cage_asset_id' => $asset->id, 'stack_position' => $level, 'tgl_masuk' => today()]);
            $blocker->save();
            $blockers[$level] = $blocker;
        }
        Location::create(['chamber' => '1', 'block' => 'A', 'lane' => 1, 'depth' => 1]);
        $firstDestination = Location::create(['chamber' => '1', 'block' => 'A', 'lane' => 1, 'depth' => 2]);
        $secondDestination = Location::create(['kode' => '1-01-03', 'chamber' => '1', 'baris' => '01', 'kolom' => 3, 'kapasitas' => 10]);
        $order = $this->order(5);
        $pick = $order->picks()->sole();
        $this->assertSame($this->cage->id, $pick->cage_id);

        $picker = app(PdaPickService::class);
        $device = (string) Str::uuid();
        $task = fn () => $picker->snapshot($this->room, $device)['tasks'][0];
        $this->assertSame(['Z-1003', 'Z-1002'], array_column($task()['relocations'], 'code'));
        $this->assertEqualsCanonicalizing([$firstDestination->kode, $secondDestination->kode], array_column($task()['relocations'], 'to'));
        $this->assertNotNull($task()['block_reason']);

        $floor = app(FloorLocationService::class);
        $floor->move($blockers[3], $firstDestination, $this->room, 'Bongkar tumpukan untuk mengambil cage');
        $this->assertSame(['Z-1002'], array_column($task()['relocations'], 'code'));
        $this->assertNotNull($task()['block_reason']);

        $floor->move($blockers[2], $secondDestination, $this->room, 'Bongkar tumpukan untuk mengambil cage');
        $this->assertSame([], $task()['relocations']);
        $this->assertNull($task()['block_reason']);
        $this->assertTrue($picker->claim($pick, $this->room, $device)['own']);
    }
}
