<?php

namespace Tests\Feature;

use App\CageStatus;
use App\Models\Cage;
use App\Models\CageAsset;
use App\Models\Customer;
use App\Models\InboundOrder;
use App\Models\Location;
use App\Models\PalletType;
use App\Models\Pick;
use App\Models\Product;
use App\Models\StockMovement;
use App\Models\User;
use App\Services\Billing\BillingBlocked;
use App\Services\Billing\BillingInputFactory;
use App\Services\OutboundDispatchService;
use App\Services\PdaPickService;
use App\Services\PendingGateOutService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class LoadingDockTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $driver;

    private Cage $cage;

    private string $device;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(now()->startOfSecond());
        $this->admin = User::factory()->admin()->create();
        $this->driver = User::factory()->forkliftDriver()->create();
        $this->device = (string) Str::uuid();
        $this->actingAs($this->admin);
        $customer = Customer::create(['kode' => 'DOCK', 'nama' => 'PT Loading Dock', 'fifo_mode' => 'strict']);
        $product = Product::create(['customer_id' => $customer->id, 'kode' => 'DOCK', 'deskripsi' => 'Produk Dock', 'uom' => 'dus', 'berat_per_dus' => 10]);
        $pallet = PalletType::create(['nama' => 'Dock', 'tare_kg' => 20]);
        $asset = CageAsset::create(['kode' => 'L-0001', 'barcode' => 'L-0001', 'pallet_type_id' => $pallet->id]);
        $inbound = InboundOrder::create(['customer_id' => $customer->id, 'tanggal' => today()]);
        $location = Location::create(['kode' => '1-01-01', 'chamber' => '1', 'baris' => '01', 'kolom' => 1, 'kapasitas' => 12]);
        $this->cage = Cage::create(['customer_id' => $customer->id, 'product_id' => $product->id, 'inbound_id' => $inbound->id, 'cage_asset_id' => $asset->id, 'pallet_type_id' => $pallet->id, 'gross_kg' => 120, 'tare_kg' => 20, 'net_kg' => 100, 'jumlah_dus_awal' => 10, 'jumlah_dus_sisa' => 10, 'lot_no' => 'LOT-L', 'tgl_masuk' => today()->subDays(3), 'status' => CageStatus::STORED, 'stock_status' => 'Normal', 'location_id' => $location->id, 'stack_position' => 1, 'placed_at' => now()]);
        StockMovement::create(['cage_id' => $this->cage->id, 'tipe' => 'IN', 'dus' => 10, 'net_kg' => 100, 'tanggal' => $this->cage->tgl_masuk, 'ref_type' => InboundOrder::class, 'ref_id' => $inbound->id]);
    }

    private function task(float $qty = 10, string $unit = 'dus'): array
    {
        $data = ['customer_id' => $this->cage->customer_id, 'lines' => [['product_id' => $this->cage->product_id, 'qty_diminta' => $qty, 'uom' => $unit]]];
        $order = app(OutboundDispatchService::class)->save(null, $data, $this->admin, (string) Str::uuid());
        $pick = $order->picks()->sole();
        $this->actingAs($this->driver);
        $task = app(PdaPickService::class)->claim($pick, $this->driver, $this->device);
        $this->travel(1)->seconds();

        return [$pick, ['operation' => 'dock_exit', 'barcode' => $this->cage->barcode, 'event_id' => (string) Str::uuid(), 'device_id' => $this->device, 'claim_token' => $task['claim_token'], 'quantity' => $qty, 'unit' => $unit, 'gross_remaining' => null, 'occurred_at' => now()->toISOString()]];
    }

    public function test_one_scan_records_stock_and_exit_once_without_gate_approval(): void
    {
        [$pick,$event] = $this->task();
        $service = app(PdaPickService::class);
        $receipt = $service->synchronize($pick, $this->driver, $event);
        $this->assertNotNull($receipt['gateout_at']);
        $this->assertSame('dock_exit', $receipt['finalization']);
        $this->assertSame($receipt, $service->synchronize($pick, $this->driver, $event));
        $this->assertSame(CageStatus::OUT, $this->cage->fresh()->status);
        $this->assertNull($this->cage->fresh()->location_id);
        $this->assertSame($this->driver->id, $pick->fresh()->gateout_by);
        $this->assertEquals($pick->fresh()->picked_at, $pick->fresh()->gateout_at);
        $this->assertSame(1, StockMovement::where('tipe', 'OUT')->count());
        $this->assertSame(0, app(PendingGateOutService::class)->query()->count());
        $this->assertSame('selesai', $pick->outboundOrder->fresh()->status);
    }

    public function test_wrong_barcode_does_not_modify_stock_or_record_exit(): void
    {
        [$pick,$event] = $this->task();
        $event['barcode'] = 'WRONG';
        $this->postJson(url('cold-storage/pda/api/sync'), $event + ['pick_id' => $pick->id])->assertStatus(409);
        $this->assertSame(0, StockMovement::where('tipe', 'OUT')->count());
        $this->assertNull($pick->fresh()->picked_at);
        $this->assertSame(10, $this->cage->fresh()->jumlah_dus_sisa);
    }

    public function test_carton_loading_rejects_fractional_quantity_and_wrong_unit_without_deducting_stock(): void
    {
        [$pick, $event] = $this->task(4);
        foreach ([['quantity' => 1.5], ['unit' => 'kg']] as $invalid) {
            $payload = array_replace($event, ['gross_remaining' => 80], $invalid);
            $this->postJson(url('cold-storage/pda/api/sync'), $payload + ['pick_id' => $pick->id])->assertStatus(422);
            $this->assertNull($pick->fresh()->picked_at);
            $this->assertSame(0, StockMovement::where('tipe', 'OUT')->count());
            $this->assertSame('100.00', $this->cage->fresh()->net_kg);
        }
    }

    public function test_weight_loading_rejects_carton_unit_without_deducting_stock(): void
    {
        $this->cage->product->update(['uom' => 'kg']);
        $this->cage->update(['jumlah_dus_awal' => null, 'jumlah_dus_sisa' => null]);
        [$pick, $event] = $this->task(40, 'kg');
        $this->postJson(url('cold-storage/pda/api/sync'), array_replace($event, ['unit' => 'dus']) + ['pick_id' => $pick->id])->assertStatus(422);
        $this->assertNull($pick->fresh()->picked_at);
        $this->assertSame(0, StockMovement::where('tipe', 'OUT')->count());
        $this->assertSame('100.00', $this->cage->fresh()->net_kg);
    }

    public function test_partial_cartons_reweigh_and_exit_preserve_original_balance_identity_and_location(): void
    {
        [$pick,$event] = $this->task(4);
        $event['gross_remaining'] = 80;
        $before = $this->cage->only(['cage_asset_id', 'lot_no', 'tgl_masuk', 'location_id']);
        app(PdaPickService::class)->synchronize($pick, $this->driver, $event);
        $this->cage->refresh();
        $this->assertEquals($before, $this->cage->only(array_keys($before)));
        $this->assertSame(6, $this->cage->jumlah_dus_sisa);
        $this->assertSame('60.00', $this->cage->net_kg);
        $this->assertSame(CageStatus::PARTIAL, $this->cage->status);
        $this->assertNotNull($pick->fresh()->gateout_at);
        $this->assertSame('40.00', $pick->fresh()->net_kg_keluar);
    }

    public function test_weight_only_partial_exit_keeps_cartons_null(): void
    {
        $this->cage->product->update(['uom' => 'kg', 'berat_per_dus' => null]);
        $this->cage->update(['jumlah_dus_awal' => null, 'jumlah_dus_sisa' => null]);
        [$pick,$event] = $this->task(30.25, 'kg');
        app(PdaPickService::class)->synchronize($pick, $this->driver, $event);
        $this->assertNull($this->cage->fresh()->jumlah_dus_sisa);
        $this->assertSame('69.75', $this->cage->fresh()->net_kg);
        $this->assertSame('30.25', $pick->fresh()->net_kg_keluar);
        $this->assertNotNull($pick->fresh()->gateout_at);
        $this->assertNull(StockMovement::where('tipe', 'OUT')->sole()->dus);
    }

    public function test_weight_only_full_loading_empties_cage_and_records_exit(): void
    {
        $this->cage->product->update(['uom' => 'kg', 'berat_per_dus' => null]);
        $this->cage->update(['jumlah_dus_awal' => null, 'jumlah_dus_sisa' => null]);
        [$pick,$event] = $this->task(100, 'kg');
        app(PdaPickService::class)->synchronize($pick, $this->driver, $event);
        $this->assertSame(CageStatus::OUT, $this->cage->fresh()->status);
        $this->assertNull($this->cage->fresh()->location_id);
        $this->assertNull($this->cage->fresh()->jumlah_dus_sisa);
        $this->assertNotNull($pick->fresh()->gateout_at);
    }

    public function test_mixed_stock_can_be_loaded_as_cartons_and_kg_with_actual_weight_accounting(): void
    {
        $this->cage->update(['jumlah_dus_awal' => 5, 'jumlah_dus_sisa' => 5, 'net_kg' => 35, 'gross_kg' => 55]);
        $this->cage->product->update(['uom' => 'kg', 'berat_per_dus' => 25]);
        $asset = CageAsset::create(['kode' => 'L-0002', 'barcode' => 'L-0002', 'pallet_type_id' => $this->cage->pallet_type_id]);
        $location = Location::create(['kode' => '1-01-02', 'chamber' => '1', 'baris' => '01', 'kolom' => 2, 'kapasitas' => 12]);
        $loose = $this->cage->replicate();
        $loose->fill(['cage_asset_id' => $asset->id, 'location_id' => $location->id, 'jumlah_dus_awal' => null, 'jumlah_dus_sisa' => null, 'net_kg' => 30, 'gross_kg' => 50, 'tgl_masuk' => today()])->save();
        $order = app(OutboundDispatchService::class)->save(null, ['customer_id' => $this->cage->customer_id, 'lines' => [['product_id' => $this->cage->product_id, 'qty_diminta' => 50, 'uom' => 'kg']]], $this->admin, (string) Str::uuid());
        $this->actingAs($this->driver);
        $service = app(PdaPickService::class);
        foreach ($order->picks()->with('cage.cageAsset')->orderBy('id')->get() as $pick) {
            $task = $service->claim($pick, $this->driver, $this->device);
            $this->travel(1)->seconds();
            $event = ['operation' => 'dock_exit', 'barcode' => $pick->cage->barcode, 'event_id' => (string) Str::uuid(), 'device_id' => $this->device, 'claim_token' => $task['claim_token'], 'quantity' => $task['planned'], 'unit' => $task['unit'], 'occurred_at' => now()->toISOString()];
            $receipt = $service->synchronize($pick, $this->driver, $event);
            $this->assertNotNull($receipt['gateout_at']);
            $this->assertSame($receipt, $service->synchronize($pick, $this->driver, $event));
        }
        $this->assertSame(2, StockMovement::where('tipe', 'OUT')->count());
        $this->assertEquals(50, StockMovement::where('tipe', 'OUT')->sum('net_kg'));
        $this->assertSame('selesai', $order->fresh()->status);
        $this->assertSame(CageStatus::OUT, $this->cage->fresh()->status);
        $this->assertNull($loose->fresh()->jumlah_dus_sisa);
        $this->assertSame('15.00', $loose->fresh()->net_kg);
        $this->assertSame($location->id, $loose->fresh()->location_id);
    }

    public function test_kg_request_from_cartons_uses_reweighed_actual_instead_of_estimate_for_completion(): void
    {
        $this->cage->update(['jumlah_dus_awal' => 5, 'jumlah_dus_sisa' => 5, 'net_kg' => 35, 'gross_kg' => 55]);
        $this->cage->product->update(['uom' => 'kg', 'berat_per_dus' => null]);
        $order = app(OutboundDispatchService::class)->save(null, ['customer_id' => $this->cage->customer_id, 'lines' => [['product_id' => $this->cage->product_id, 'qty_diminta' => 10, 'uom' => 'kg']]], $this->admin, (string) Str::uuid());
        $pick = $order->picks()->sole();
        $this->assertSame(2, $pick->dus_rencana);
        $this->assertSame('14.00', $pick->net_kg_rencana);
        $this->actingAs($this->driver);
        $service = app(PdaPickService::class);
        $task = $service->claim($pick, $this->driver, $this->device);
        $this->travel(1)->seconds();
        $event = ['operation' => 'dock_exit', 'barcode' => $this->cage->barcode, 'event_id' => (string) Str::uuid(), 'device_id' => $this->device, 'claim_token' => $task['claim_token'], 'quantity' => 2, 'unit' => 'dus', 'occurred_at' => now()->toISOString()];
        $this->postJson(url('cold-storage/pda/api/sync'), $event + ['pick_id' => $pick->id])->assertStatus(409);
        $this->assertNull($pick->fresh()->picked_at);
        $service->synchronize($pick, $this->driver, $event + ['gross_remaining' => 47]); // 27 kg remain, actual exit 8 kg.
        $this->assertSame('8.00', $pick->fresh()->net_kg_keluar);
        $this->assertSame('27.00', $this->cage->fresh()->net_kg);
        $this->assertSame(3, $this->cage->fresh()->jumlah_dus_sisa);
        $this->assertSame('proses', $order->fresh()->status);
        $this->assertTrue($order->fresh()->hasRemainingDemand());
    }

    public function test_invalid_reweigh_rolls_back_pick_exit_and_movement(): void
    {
        [$pick,$event] = $this->task(4);
        $event['gross_remaining'] = 120;
        $this->postJson(url('cold-storage/pda/api/sync'), $event + ['pick_id' => $pick->id])->assertStatus(409);
        $this->assertNull($pick->fresh()->picked_at);
        $this->assertNull($pick->fresh()->gateout_at);
        $this->assertSame(0, StockMovement::where('tipe', 'OUT')->count());
    }

    public function test_claim_device_event_and_clock_cannot_be_reused_with_changed_payload(): void
    {
        [$pick,$event] = $this->task();
        $service = app(PdaPickService::class);
        foreach ([['device_id' => (string) Str::uuid()], ['occurred_at' => now()->addHour()->toISOString()], ['operation' => 'pick_only']] as $change) {
            try {
                $service->synchronize($pick, $this->driver, array_replace($event, $change));
                $this->fail('Invalid event accepted');
            } catch (ValidationException $e) {
                $this->assertArrayHasKey('task', $e->errors());
            }
        }
        $service->synchronize($pick, $this->driver, $event);
        try {
            $service->synchronize($pick, $this->driver, array_replace($event, ['barcode' => 'OTHER']));
            $this->fail('Changed replay accepted');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('task', $e->errors());
        }
        $this->assertSame(1, StockMovement::where('tipe', 'OUT')->count());
    }

    public function test_offline_exit_uses_occurred_time_in_billing_instead_of_sync_time(): void
    {
        [$pick,$event] = $this->task();
        $at = now()->copy();
        $this->travel(2)->hours();
        app(PdaPickService::class)->synchronize($pick, $this->driver, $event);
        $this->assertEquals($at, $pick->fresh()->gateout_at);
        $this->assertTrue($pick->fresh()->gateout_recorded_at->gt($at));
        $input = app(BillingInputFactory::class)->fromCage($this->cage->fresh());
        $this->assertCount(1, $input->exits);
        $this->assertSame($at->toDateString(), $input->exits[0]->tanggal->toDateString());
    }

    public function test_billing_waits_for_prepared_dock_task_to_be_synchronized(): void
    {
        [$pick,$event] = $this->task();
        try {
            app(PendingGateOutService::class)->assertBillable($this->cage->customer, now()->startOfMonth());
            $this->fail('Unknown offline result billed');
        } catch (BillingBlocked $e) {
            $this->assertStringContainsString('loading dock', $e->getMessage());
        }
        app(PdaPickService::class)->synchronize($pick, $this->driver, $event);
        app(PendingGateOutService::class)->assertBillable($this->cage->customer, now()->startOfMonth());
        $this->assertNotNull($pick->fresh()->gateout_at);
    }

    public function test_old_task_keeps_pick_only_semantics_for_previously_saved_queue(): void
    {
        [$pick,$event] = $this->task();
        $pick->outboundOrder->update(['dock_finalization' => false]);
        $pick->refresh()->update(['pda_device_id' => null, 'pda_user_id' => null, 'pda_claim_token' => null, 'pda_claimed_at' => null, 'pda_snapshot_hash' => null]);
        $task = app(PdaPickService::class)->claim($pick->fresh(), $this->driver, $this->device);
        $event['claim_token'] = $task['claim_token'];
        unset($event['operation'],$event['barcode']);
        $event['occurred_at'] = now()->toISOString();
        $receipt = app(PdaPickService::class)->synchronize($pick->fresh(), $this->driver, $event);
        $this->assertNull($receipt['gateout_at']);
        $this->assertSame('pick_only', $receipt['finalization']);
        $this->assertSame(CageStatus::PICKED, $this->cage->fresh()->status);
    }

    public function test_underfulfilled_actual_is_visible_as_open_demand_not_completed_order(): void
    {
        [$pick,$event] = $this->task(10);
        $event['quantity'] = 4;
        $event['gross_remaining'] = 80;
        app(PdaPickService::class)->synchronize($pick, $this->driver, $event);
        $this->assertSame('proses', $pick->outboundOrder->fresh()->status);
        $this->assertTrue($pick->outboundOrder->fresh()->hasRemainingDemand());
        $this->actingAs($this->admin);
        $line = $pick->outboundLine;
        app(OutboundDispatchService::class)->save($pick->outbound_id, ['customer_id' => $this->cage->customer_id, 'lines' => [$line->only(['id', 'product_id', 'qty_diminta', 'uom'])]], $this->admin, (string) Str::uuid());
        $this->assertSame(6, Pick::whereNull('picked_at')->sole()->dus_rencana);
        $this->assertSame(1, StockMovement::where('tipe', 'OUT')->count());
    }
}
