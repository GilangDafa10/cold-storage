<?php

namespace Tests\Feature;

use App\CageStatus;
use App\Filament\Pages\ScanPutaway;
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
        $firstDestination = Location::create(['kode' => '1-01-02', 'chamber' => '1', 'baris' => '01', 'kolom' => 2, 'kapasitas' => 10]);
        $secondDestination = Location::create(['kode' => '1-01-03', 'chamber' => '1', 'baris' => '01', 'kolom' => 3, 'kapasitas' => 10]);
        $order = $this->order(5);
        $pick = $order->picks()->sole();
        $this->assertSame($this->cage->id, $pick->cage_id);

        $picker = app(PdaPickService::class);
        $device = (string) Str::uuid();
        $task = fn () => $picker->snapshot($this->room, $device)['tasks'][0];
        $this->assertSame(['Z-1003', 'Z-1002'], array_column($task()['relocations'], 'code'));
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
