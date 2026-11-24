<?php

namespace Tests\Feature;

use App\CageStatus;
use App\Filament\Pages\ScanPutaway;
use App\Models\ActivityLog;
use App\Models\Cage;
use App\Models\CageAsset;
use App\Models\Customer;
use App\Models\InboundOrder;
use App\Models\Location;
use App\Models\OutboundOrder;
use App\Models\PalletType;
use App\Models\Pick;
use App\Models\Product;
use App\Models\Setting;
use App\Models\User;
use App\Services\AdminDockService;
use App\Services\LocationSuggestionService;
use App\Services\PdaPutawayService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\TestCase;

class ReturnLocationPriorityTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $driver;

    private Customer $customer;

    private Product $product;

    private PalletType $pallet;

    private int $sequence = 0;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(now()->startOfSecond());
        $this->withoutVite();
        $this->actingAs($this->admin = User::factory()->admin()->create());
        $this->driver = User::factory()->create(['role' => 'forklift_driver', 'forklift_zone' => 'room']);
        $this->customer = Customer::create(['kode' => 'RETURN', 'nama' => 'PT Pengembalian']);
        $this->product = Product::create(['customer_id' => $this->customer->id, 'kode' => 'RETURN-SKU', 'deskripsi' => 'Barang sisa', 'uom' => 'dus']);
        $this->pallet = PalletType::create(['nama' => 'Palet return', 'tare_kg' => 20]);
    }

    private function location(string $room = '1', int $lane = 1, int $depth = 1, array $extra = []): Location
    {
        return Location::create(array_replace(['chamber' => $room, 'block' => 'A', 'lane' => $lane, 'depth' => $depth,
            'kapasitas' => 3, 'status' => 'normal'], $extra));
    }

    private function cage(?Location $location = null, array $extra = []): Cage
    {
        $code = 'RET-'.++$this->sequence;
        $asset = CageAsset::create(['kode' => $code, 'barcode' => $code, 'pallet_type_id' => $this->pallet->id]);
        $order = InboundOrder::create(['customer_id' => $this->customer->id, 'tanggal' => today()]);

        return Cage::create(array_replace(['cage_asset_id' => $asset->id, 'customer_id' => $this->customer->id,
            'product_id' => $this->product->id, 'inbound_id' => $order->id, 'pallet_type_id' => $this->pallet->id,
            'status' => $location ? CageStatus::STORED : CageStatus::PARTIAL, 'stock_status' => 'Normal',
            'location_id' => $location?->id, 'stack_position' => $location ? 1 : null,
            'return_pending_at' => $location ? null : now(), 'jumlah_dus_awal' => 10, 'jumlah_dus_sisa' => 10,
            'gross_kg' => 120, 'tare_kg' => 20, 'net_kg' => 100, 'lot_no' => 'RETURN-LOT', 'tgl_masuk' => today()->subDays(10)], $extra));
    }

    private function returning(Location $source): Cage
    {
        return $this->cage(extra: ['planned_location_id' => $source->id, 'planned_location_code' => $source->kode]);
    }

    private function suggest(Cage $cage): ?Location
    {
        return app(LocationSuggestionService::class)->suggest($cage->fresh());
    }

    private function event(Cage $cage, array $claim, string $device): array
    {
        return ['event_id' => (string) Str::uuid(), 'cage_id' => $cage->id, 'device_id' => $device,
            'claim_token' => $claim['claim_token'], 'location_id' => $claim['location_id'],
            'location_code' => $claim['location'], 'barcode' => $cage->barcode, 'occurred_at' => now()->toISOString()];
    }

    private function preparedPick(Cage $cage, Location $source): Pick
    {
        $order = OutboundOrder::create(['customer_id' => $this->customer->id, 'tanggal' => today(), 'status' => 'proses',
            'dock_finalization' => true, 'zoned_workflow' => true]);
        $cage->update(['status' => CageStatus::STORED, 'return_pending_at' => null, 'in_transit_at' => now(),
            'planned_location_id' => $source->id, 'planned_location_code' => $source->kode]);

        $line = $order->lines()->create(['product_id' => $this->product->id, 'qty_diminta' => 2, 'uom' => 'dus']);

        return Pick::create(['outbound_id' => $order->id, 'outbound_line_id' => $line->id, 'cage_id' => $cage->id, 'dus_rencana' => 2,
            'net_kg_rencana' => 20, 'room_prepared_at' => now(), 'source_location_code' => $source->kode, 'source_level' => 1]);
    }

    public function test_original_stack_wins_over_other_lanes_and_arrival_storage_preferences(): void
    {
        $empty = $this->location('1');
        $same = $this->location('2');
        $source = $this->location('3');
        $this->cage($same);
        $this->cage($source);
        $return = $this->returning($source);
        $return->inboundOrder->update(['storage_plans' => [['product_id' => $this->product->id, 'expected_cages' => 1, 'storage_type' => 'rack']]]);
        $this->assertSame($source->id, $this->suggest($return)->id);
        $this->assertNotSame($empty->id, $this->suggest($return)->id);
    }

    public function test_full_original_stack_falls_back_to_same_customer_sku_lane_before_empty_slot(): void
    {
        Setting::current()->update(['max_stack_height' => 1]);
        $this->location('1');
        $source = $this->location('2');
        $this->cage($source);
        $front = $this->location('3');
        $rear = $this->location('3', depth: 2);
        $this->cage($rear);
        $this->assertSame($front->id, $this->suggest($this->returning($source))->id);
    }

    public function test_return_to_an_empty_front_prefers_the_back_of_the_lane(): void
    {
        $front = $this->location();
        $rear = $this->location(depth: 2);
        $this->assertSame($rear->id, $this->suggest($this->returning($front))?->id);
    }

    public function test_pending_same_sku_lane_is_grouped_before_empty_lane(): void
    {
        $this->location('1');
        $source = $this->location('2', extra: ['status' => 'blocked']);
        $front = $this->location('3');
        $rear = $this->location('3', depth: 2);
        $this->cage(extra: ['status' => CageStatus::PENDING, 'return_pending_at' => null, 'planned_location_id' => $rear->id]);
        $this->assertSame($rear->id, $this->suggest($this->returning($source))->id);
        $this->assertNotSame($front->id, $this->suggest($this->returning($source))->id);
    }

    public function test_legacy_same_sku_stack_is_preferred_before_empty_slot(): void
    {
        $this->location('1');
        $source = $this->location('2', extra: ['status' => 'blocked']);
        $same = Location::create(['kode' => '3-01-01', 'chamber' => '3', 'baris' => '01', 'kolom' => 1, 'kapasitas' => 3]);
        $this->cage($same);
        $this->assertSame($same->id, $this->suggest($this->returning($source))->id);
    }

    public function test_wrong_customer_or_sku_lane_is_skipped_for_an_empty_compatible_slot(): void
    {
        $source = $this->location('1', extra: ['status' => 'blocked']);
        $wrongSku = $this->location('2');
        $wrongCustomer = $this->location('3');
        $empty = $this->location('4');
        $otherProduct = Product::create(['customer_id' => $this->customer->id, 'kode' => 'OTHER', 'deskripsi' => 'Lain', 'uom' => 'dus']);
        $this->cage($wrongSku, ['product_id' => $otherProduct->id]);
        $otherCustomer = Customer::create(['kode' => 'OTHER', 'nama' => 'Customer lain']);
        $this->cage($wrongCustomer, ['customer_id' => $otherCustomer->id]);
        $this->assertSame($empty->id, $this->suggest($this->returning($source))->id);
    }

    public function test_blocked_access_full_reservations_and_offline_front_lock_are_skipped(): void
    {
        Setting::current()->update(['max_stack_height' => 1]);
        $source = $this->location('1', extra: ['status' => 'blocked']);
        $front = $this->location('2');
        $this->location('2', depth: 2);
        $this->cage($front);
        $locked = $this->location('3');
        $this->location('3', depth: 2);
        $this->cage(extra: ['status' => CageStatus::PENDING, 'return_pending_at' => null, 'planned_location_id' => $locked->id,
            'putaway_device_id' => (string) Str::uuid()]);
        $reserved = $this->location('4');
        $this->cage(extra: ['status' => CageStatus::PENDING, 'return_pending_at' => null, 'planned_location_id' => $reserved->id]);
        $safe = $this->location('5');
        $this->assertSame($safe->id, $this->suggest($this->returning($source))->id);
    }

    public function test_zone_rules_remain_mandatory_for_return_destinations(): void
    {
        $source = $this->location('1');
        $safe = $this->location('2');
        $this->product->update(['storage_category' => 'meat', 'halal_status' => 'halal']);
        Setting::current()->update(['room_storage_rules' => [
            ['chamber' => '1', 'size' => 'unclassified', 'halal_policy' => 'non_halal', 'categories' => []],
            ['chamber' => '2', 'size' => 'unclassified', 'halal_policy' => 'halal', 'categories' => []],
        ]]);
        $this->assertSame($safe->id, $this->suggest($this->returning($source))->id);
    }

    public function test_admin_weigh_reserves_fallback_and_offline_return_records_stock_only_once(): void
    {
        Setting::current()->update(['max_stack_height' => 2]);
        $source = $this->location('1');
        $this->cage($source);
        $this->cage($source, ['stack_position' => 2]);
        $target = $this->location('2');
        $this->cage($target);
        $cage = $this->cage();
        $pick = $this->preparedPick($cage, $source);
        $original = $cage->fresh()->only(['cage_asset_id', 'lot_no', 'tgl_masuk']);
        app(AdminDockService::class)->weigh($pick, 2, 100, $cage->barcode, null, $this->admin);
        $this->assertSame($target->id, $cage->fresh()->planned_location_id);
        $this->assertSame($source->kode, $pick->fresh()->source_location_code);
        $log = ActivityLog::where('aksi', 'outbound.kembali_kamar')->sole();
        $this->assertSame($source->kode, $log->metadata['source_location_code']);
        $this->assertSame($target->kode, $log->metadata['location_code']);
        $this->actingAs($this->driver);
        $device = (string) Str::uuid();
        $claim = app(PdaPutawayService::class)->claim($cage, $this->driver, $device);
        $event = $this->event($cage, $claim, $device);
        $this->travel(2)->hours();
        $receipt = $this->postJson('/cold-storage/pda/api/putaway-sync', $event)->assertOk()->assertJsonPath('data.returning', true)->json();
        $this->postJson('/cold-storage/pda/api/putaway-sync', $event)->assertOk()->assertExactJson($receipt);
        $fresh = $cage->fresh();
        $this->assertSame(CageStatus::PARTIAL, $fresh->status);
        $this->assertSame(8, $fresh->jumlah_dus_sisa);
        $this->assertSame('80.00', $fresh->net_kg);
        $this->assertSame($target->id, $fresh->location_id);
        $this->assertSame(2, $fresh->stack_position);
        $this->assertEquals($original, $fresh->only(array_keys($original)));
        $this->assertNull($fresh->return_pending_at);
        $this->assertDatabaseCount('stock_movements', 1);
        $this->assertDatabaseCount('putaway_events', 1);
    }

    public function test_no_destination_does_not_lose_weighing_and_original_is_recovered_when_available(): void
    {
        $source = $this->location(extra: ['status' => 'blocked']);
        $cage = $this->cage();
        $pick = $this->preparedPick($cage, $source);
        app(AdminDockService::class)->weigh($pick, 2, 100, $cage->barcode, null, $this->admin);
        $this->assertNotNull($pick->fresh()->admin_weighed_at);
        $this->assertNull($cage->fresh()->planned_location_id);
        $this->assertNotNull($cage->fresh()->return_pending_at);
        $this->actingAs($this->driver);
        $device = (string) Str::uuid();
        $this->postJson('/cold-storage/pda/api/putaway-claim', ['cage_id' => $cage->id, 'device_id' => $device])->assertUnprocessable();
        $this->assertNull($cage->fresh()->putaway_claim_token);
        $this->assertDatabaseCount('stock_movements', 1);
        $source->update(['status' => 'normal']);
        $this->location('2');
        $this->postJson('/cold-storage/pda/api/putaway-claim', ['cage_id' => $cage->id, 'device_id' => $device])->assertOk()->assertJsonPath('data.location_id', $source->id);
    }

    public function test_original_stack_is_rechecked_before_offline_preparation(): void
    {
        $source = $this->location(extra: ['status' => 'blocked']);
        $fallback = $this->location('2');
        $cage = $this->cage();
        $pick = $this->preparedPick($cage, $source);
        app(AdminDockService::class)->weigh($pick, 2, 100, $cage->barcode, null, $this->admin);
        $this->assertSame($fallback->id, $cage->fresh()->planned_location_id);
        $source->update(['status' => 'normal']);
        $this->actingAs($this->driver);
        $this->postJson('/cold-storage/pda/api/putaway-claim', ['cage_id' => $cage->id, 'device_id' => (string) Str::uuid()])
            ->assertOk()->assertJsonPath('data.location_id', $source->id);
        $this->assertSame($source->id, $cage->fresh()->planned_location_id);
        $this->assertTrue($fallback->fresh()->canReceive());
    }

    public function test_unclaimed_stale_target_is_recomputed_but_prepared_offline_target_never_changes(): void
    {
        $source = $this->location(extra: ['status' => 'blocked']);
        $target = $this->location('2');
        $return = $this->returning($source);
        $this->actingAs($this->driver);
        $device = (string) Str::uuid();
        $claim = $this->postJson('/cold-storage/pda/api/putaway-claim', ['cage_id' => $return->id, 'device_id' => $device])
            ->assertOk()->assertJsonPath('data.location_id', $target->id)->json('data');
        $event = $this->event($return, $claim, $device);
        $source->update(['status' => 'normal']);
        $target->update(['status' => 'blocked']);
        $this->assertSame($target->id, $this->suggest($return)->id);
        $this->postJson('/cold-storage/pda/api/putaway-claim', ['cage_id' => $return->id, 'device_id' => $device])
            ->assertOk()->assertJsonPath('data.claim_token', $claim['claim_token'])->assertJsonPath('data.location_id', $target->id);
        $this->postJson('/cold-storage/pda/api/putaway-sync', $event)->assertConflict();
        $this->assertSame($target->id, $return->fresh()->planned_location_id);
        $this->assertSame($claim['claim_token'], $return->fresh()->putaway_claim_token);
        $this->assertNull($return->fresh()->location_id);
        $this->assertDatabaseCount('putaway_events', 0);
        $this->assertDatabaseCount('stock_movements', 0);
        $target->update(['status' => 'normal']);
        $this->postJson('/cold-storage/pda/api/putaway-sync', $event)->assertOk()->assertJsonPath('data.location_id', $target->id);
    }

    public function test_online_putaway_uses_the_same_return_suggestion(): void
    {
        $this->withSession(['pda_device_id' => (string) Str::uuid()]);
        $source = $this->location(extra: ['status' => 'blocked']);
        $target = $this->location('2');
        $cage = $this->returning($source);
        $this->actingAs($this->driver);
        $page = Livewire::test(ScanPutaway::class)->call('selectCage', $cage->cage_id)
            ->assertSet('suggestedLocationId', $target->id)
            ->assertSet('scannedLocationId', $target->id)->assertSet('step', 'confirm');
        $this->assertSame($target->id, $this->suggest($cage)->id);
        $this->assertSame($target->kode, $cage->fresh()->planned_location_code);
        $this->assertSame(app(PdaPutawayService::class)->fingerprint($cage->fresh()), $cage->fresh()->putaway_snapshot_hash);
        // Reopening must retain the prepared destination even if the old one becomes available.
        $source->update(['status' => 'normal']);
        $page->call('selectCage', $cage->cage_id)->assertSet('suggestedLocationId', $target->id)
            ->call('savePutaway')->assertSet('status', 'success');
        $this->assertSame($target->id, $cage->fresh()->location_id);
        $this->assertSame(CageStatus::PARTIAL, $cage->fresh()->status);
        $this->assertSame('100.00', $cage->fresh()->net_kg);
        $this->assertDatabaseCount('stock_movements', 0);
    }
}
