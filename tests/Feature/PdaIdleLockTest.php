<?php

namespace Tests\Feature;

use App\CageStatus;
use App\Filament\Pages\Auth\Login;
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
use App\Services\PdaDeviceService;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\TestCase;

class PdaIdleLockTest extends TestCase
{
    use RefreshDatabase;

    private User $driver;

    private string $device;

    private Cage $cage;

    private Pick $pick;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->travelTo(now()->startOfSecond());
        $this->driver = User::factory()->forkliftDriver()->create(['password' => 'idle-password', 'pda_pin' => '012345']);
        $this->device = (string) Str::uuid();
        $customer = Customer::create(['kode' => 'IDLE', 'nama' => 'Idle test']);
        $product = Product::create(['customer_id' => $customer->id, 'kode' => 'IDLE-SKU', 'deskripsi' => 'Idle test', 'uom' => 'dus']);
        $pallet = PalletType::create(['nama' => 'Idle pallet', 'tare_kg' => 20]);
        $asset = CageAsset::create(['kode' => 'IDLE-01', 'barcode' => 'IDLE-01', 'pallet_type_id' => $pallet->id]);
        $inbound = InboundOrder::create(['customer_id' => $customer->id, 'tanggal' => today()]);
        $location = Location::create(['kode' => '4-01-01', 'chamber' => '4', 'baris' => '01', 'kolom' => 1, 'kapasitas' => 3]);
        $this->cage = Cage::create(['cage_asset_id' => $asset->id, 'inbound_id' => $inbound->id, 'customer_id' => $customer->id, 'product_id' => $product->id,
            'pallet_type_id' => $pallet->id, 'jumlah_dus_awal' => 10, 'jumlah_dus_sisa' => 10, 'gross_kg' => 120, 'tare_kg' => 20, 'net_kg' => 100,
            'lot_no' => 'IDLE', 'status' => CageStatus::STORED, 'stock_status' => 'Normal', 'tgl_masuk' => today()->subDay(), 'location_id' => $location->id, 'stack_position' => 1]);
        $order = OutboundOrder::create(['customer_id' => $customer->id, 'tanggal' => today(), 'status' => 'proses']);
        $line = OutboundLine::create(['outbound_id' => $order->id, 'product_id' => $product->id, 'qty_diminta' => 10, 'uom' => 'dus']);
        $this->pick = Pick::create(['outbound_id' => $order->id, 'outbound_line_id' => $line->id, 'cage_id' => $this->cage->id, 'dus_rencana' => 10]);
        $this->actingAs($this->driver);
        $this->snapshot()->assertOk();
    }

    private function snapshot(string $activity = '0')
    {
        return $this->withHeader('X-PDA-Activity', $activity)->getJson('/cold-storage/pda/api?device_id='.$this->device);
    }

    private function claim(): array
    {
        return $this->postJson('/cold-storage/pda/api/claim', ['device_id' => $this->device, 'pick_id' => $this->pick->id])->assertOk()->json('data');
    }

    private function event(array $task): array
    {
        return ['device_id' => $this->device, 'pick_id' => $this->pick->id, 'event_id' => (string) Str::uuid(), 'claim_token' => $task['claim_token'],
            'quantity' => 10, 'occurred_at' => now()->toISOString(), 'gross_remaining' => null];
    }

    private function relogin(?string $device = null): void
    {
        auth()->logout();
        Livewire::test(Login::class)->fillForm(['username' => $this->driver->username, 'password' => '012345'])
            ->call('authenticate', $device ?? $this->device)->assertHasNoFormErrors();
    }

    public function test_expiry_boundary_and_background_polling_do_not_extend_operator_activity(): void
    {
        $task = $this->claim();
        $start = $this->driver->fresh()->pda_last_active_at;
        $this->travel(29)->minutes();
        $this->travel(59)->seconds();
        $this->snapshot()->assertOk()->assertJsonPath('data.tasks.0.claim_token', $task['claim_token']);
        $this->assertTrue($start->equalTo($this->driver->fresh()->pda_last_active_at));
        $this->travel(1)->seconds();
        $this->snapshot('1')->assertConflict()->assertJsonPath('data.device_conflict', true);
        $this->assertNull($this->driver->fresh()->pda_device_id);
        $this->assertNull($this->pick->fresh()->pda_claim_token);
        $this->assertSame(1, $this->driver->fresh()->pda_binding_version);
        $this->assertSame(0, StockMovement::count());
    }

    public function test_real_interaction_renews_but_invalid_device_never_renews_activity(): void
    {
        $this->claim();
        $this->travel(20)->minutes();
        $this->snapshot('1')->assertOk();
        $renewed = $this->driver->fresh()->pda_last_active_at;
        $this->travel(20)->minutes();
        $this->getJson('/cold-storage/pda/api?device_id='.Str::uuid())->assertConflict();
        $this->assertTrue($renewed->equalTo($this->driver->fresh()->pda_last_active_at));
        $this->snapshot('0')->assertOk();
        $this->travel(10)->minutes();
        $this->artisan('pda:release-idle')->expectsOutput('1 PDA tidak aktif dilepas.')->assertSuccessful();
    }

    public function test_activity_heartbeat_renews_operator_while_a_map_or_open_form_pauses_list_polling(): void
    {
        $this->claim();
        $this->travel(29)->minutes();
        $this->postJson('/cold-storage/pda/api/activity', ['device_id' => $this->device])->assertOk()->assertJsonPath('data.active', true);
        $this->assertTrue(now()->equalTo($this->driver->fresh()->pda_last_active_at));
        $this->travel(29)->minutes();
        $this->artisan('pda:release-idle')->expectsOutput('0 PDA tidak aktif dilepas.')->assertSuccessful();
        $this->travel(1)->minutes();
        $this->postJson('/cold-storage/pda/api/activity', ['device_id' => $this->device])->assertConflict();
        $this->assertNull($this->pick->fresh()->pda_claim_token);
    }

    public function test_command_releases_pick_and_putaway_claims_without_changing_stock_or_accepted_stage(): void
    {
        $this->claim();
        $putaway = $this->cage->replicate(['cage_id', 'barcode', 'receipt_number', 'cage_asset_id']);
        $asset = CageAsset::create(['kode' => 'IDLE-02', 'barcode' => 'IDLE-02', 'pallet_type_id' => $this->cage->pallet_type_id]);
        $putaway->fill(['cage_asset_id' => $asset->id, 'status' => CageStatus::PENDING, 'location_id' => null, 'stack_position' => null,
            'planned_location_id' => $this->cage->location_id, 'planned_location_code' => $this->cage->location->kode,
            'putaway_user_id' => $this->driver->id, 'putaway_device_id' => $this->device, 'putaway_claim_token' => (string) Str::uuid(), 'putaway_claimed_at' => now()]);
        $putaway->save();
        $before = $this->cage->fresh()->getAttributes();
        $this->pick->outboundOrder->update(['zoned_workflow' => true]);
        $this->pick->update(['picked_at' => now(), 'admin_weighed_at' => now(), 'room_prepared_at' => now(), 'dus_aktual' => 4, 'net_kg_keluar' => 40]);
        $stage = $this->pick->fresh()->only(['picked_at', 'admin_weighed_at', 'room_prepared_at', 'dus_aktual', 'net_kg_keluar']);
        $this->travel(30)->minutes();
        $this->artisan('pda:release-idle')->assertSuccessful();
        $this->assertNull($putaway->fresh()->putaway_claim_token);
        $this->assertSame(CageStatus::PENDING, $putaway->fresh()->status);
        $this->assertSame($before, $this->cage->fresh()->getAttributes());
        $this->assertEquals($stage, $this->pick->fresh()->only(array_keys($stage)));
        $this->assertNull($this->pick->fresh()->pda_device_id);
        $this->assertSame(0, StockMovement::count());
        $log = ActivityLog::where('aksi', 'pda.device_expired')->sole();
        $this->assertNull($log->user_id);
        $metadata = is_array($log->metadata) ? $log->metadata : json_decode($log->metadata, true);
        $this->assertSame('system', $metadata['actor']['type']);
        $this->assertSame([$this->pick->id], $metadata['released_pick_ids']);
        $this->assertSame([$putaway->id], $metadata['released_cage_ids']);
        $this->artisan('pda:release-idle')->expectsOutput('0 PDA tidak aktif dilepas.')->assertSuccessful();
        $this->assertSame(1, ActivityLog::where('aksi', 'pda.device_expired')->count());
    }

    public function test_stale_session_and_offline_event_cannot_overwrite_a_new_operators_claim(): void
    {
        $event = $this->event($this->claim());
        $this->travel(30)->minutes();
        $this->artisan('pda:release-idle')->assertSuccessful();
        $this->postJson('/cold-storage/pda/api/sync', $event)->assertConflict();
        $other = User::factory()->forkliftDriver()->create();
        $otherDevice = (string) Str::uuid();
        $this->actingAs($other)->withSession(['pda_binding_version' => 0]);
        $new = $this->postJson('/cold-storage/pda/api/claim', ['device_id' => $otherDevice, 'pick_id' => $this->pick->id])->assertOk()->json('data');
        $this->relogin();
        $this->postJson('/cold-storage/pda/api/sync', $event)->assertUnprocessable();
        $this->assertSame($new['claim_token'], $this->pick->fresh()->pda_claim_token);
        $this->assertSame($other->id, $this->pick->fresh()->pda_user_id);
        $this->assertNull($this->pick->fresh()->picked_at);
        $this->assertSame(100., (float) $this->cage->fresh()->net_kg);
        $this->assertSame(0, StockMovement::count());
    }

    public function test_valid_new_device_login_can_expire_a_lock_without_waiting_for_scheduler(): void
    {
        $this->claim();
        $this->travel(30)->minutes();
        $this->device = (string) Str::uuid();
        $this->relogin();
        $this->snapshot()->assertOk()->assertJsonPath('data.tasks.0.claimed', false);
        $this->assertSame($this->device, $this->driver->fresh()->pda_device_id);
        $this->assertSame(1, session('pda_binding_version'));
    }

    public function test_wrong_credentials_never_release_an_expired_account_lock(): void
    {
        $this->claim();
        $this->travel(31)->minutes();
        auth()->logout();
        Livewire::test(Login::class)->fillForm(['username' => $this->driver->username, 'password' => 'incorrect'])
            ->call('authenticate', (string) Str::uuid())->assertHasErrors(['data.username']);
        $this->assertNotNull($this->pick->fresh()->pda_claim_token);
        $this->assertSame(0, ActivityLog::where('aksi', 'pda.device_expired')->count());
    }

    public function test_accepted_receipt_survives_expiry_and_retry_never_deducts_stock_twice(): void
    {
        $event = $this->event($this->claim());
        $receipt = $this->postJson('/cold-storage/pda/api/sync', $event)->assertOk()->json('data');
        $before = $this->cage->fresh()->getAttributes();
        $count = StockMovement::count();
        $this->travel(30)->minutes();
        $this->artisan('pda:release-idle')->assertSuccessful();
        $this->assertSame($this->driver->id, $this->pick->fresh()->pda_user_id);
        $this->relogin();
        $this->postJson('/cold-storage/pda/api/sync', $event)->assertOk()->assertJsonPath('data', $receipt);
        $this->assertSame($before, $this->cage->fresh()->getAttributes());
        $this->assertSame($count, StockMovement::count());
    }

    public function test_expired_session_can_open_login_form_instead_of_redirecting_back_to_locked_workspace(): void
    {
        $this->claim();
        $this->travel(30)->minutes();
        $this->snapshot()->assertConflict();
        Livewire::test(Login::class)->assertSet('data.username', null);
        $this->assertGuest();
        $this->relogin();
        $this->snapshot()->assertOk();
    }

    public function test_configured_timeout_is_used_and_backoffice_accounts_are_not_expired(): void
    {
        config(['session.pda_lock_idle_minutes' => 45]);
        $this->travel(30)->minutes();
        $this->artisan('pda:release-idle')->expectsOutput('0 PDA tidak aktif dilepas.')->assertSuccessful();
        $admin = User::factory()->admin()->create();
        $admin->forceFill(['pda_device_id' => (string) Str::uuid(), 'pda_last_active_at' => now()->subDay()])->save();
        $this->assertFalse(app(PdaDeviceService::class)->expireInactive($admin));
        $this->travel(15)->minutes();
        $this->artisan('pda:release-idle')->expectsOutput('1 PDA tidak aktif dilepas.')->assertSuccessful();
        $this->assertNotNull($admin->fresh()->pda_device_id);
    }

    public function test_legacy_claim_without_account_binding_is_released_and_hidden_fields_stay_private(): void
    {
        $this->claim();
        $this->driver->forceFill(['pda_device_id' => null, 'pda_device_bound_at' => null, 'pda_last_active_at' => null])->save();
        $this->travel(30)->minutes();
        $this->artisan('pda:release-idle')->expectsOutput('1 PDA tidak aktif dilepas.')->assertSuccessful();
        $this->assertNull($this->pick->fresh()->pda_claim_token);
        $this->assertArrayNotHasKey('pda_last_active_at', $this->driver->fresh()->toArray());
    }

    public function test_putaway_receipt_survives_expiry_and_a_later_retry_does_not_place_twice(): void
    {
        $location = Location::create(['kode' => '4-01-02', 'chamber' => '4', 'baris' => '01', 'kolom' => 2, 'kapasitas' => 3]);
        $asset = CageAsset::create(['kode' => 'IDLE-RETURN', 'barcode' => 'IDLE-RETURN', 'pallet_type_id' => $this->cage->pallet_type_id]);
        $cage = $this->cage->replicate(['cage_id', 'barcode', 'receipt_number', 'cage_asset_id']);
        $cage->fill(['cage_asset_id' => $asset->id, 'status' => CageStatus::PENDING, 'location_id' => null, 'stack_position' => null,
            'planned_location_id' => $location->id, 'planned_location_code' => $location->kode])->save();
        $claim = $this->postJson('/cold-storage/pda/api/putaway-claim', ['device_id' => $this->device, 'cage_id' => $cage->id])->assertOk()->json('data');
        $event = ['device_id' => $this->device, 'cage_id' => $cage->id, 'event_id' => (string) Str::uuid(), 'claim_token' => $claim['claim_token'],
            'barcode' => $cage->barcode, 'location_id' => $location->id, 'location_code' => $location->kode, 'occurred_at' => now()->toISOString()];
        $receipt = $this->postJson('/cold-storage/pda/api/putaway-sync', $event)->assertOk()->json('data');
        $before = $cage->fresh()->getAttributes();
        $this->travel(30)->minutes();
        $this->artisan('pda:release-idle')->assertSuccessful();
        $this->relogin();
        $this->postJson('/cold-storage/pda/api/putaway-sync', $event)->assertOk()->assertJsonPath('data', $receipt);
        $this->assertSame($before, $cage->fresh()->getAttributes());
        $this->assertDatabaseCount('putaway_events', 1);
    }

    public function test_expired_idle_user_cannot_release_other_active_users_claims(): void
    {
        $this->claim();
        $other = User::factory()->forkliftDriver()->create();
        $device = (string) Str::uuid();
        $this->travel(20)->minutes();
        $other->forceFill(['pda_device_id' => $device, 'pda_device_bound_at' => now(), 'pda_last_active_at' => now()])->save();
        $this->travel(10)->minutes();
        $this->artisan('pda:release-idle')->expectsOutput('1 PDA tidak aktif dilepas.')->assertSuccessful();
        $this->assertSame($device, $other->fresh()->pda_device_id);
        $this->assertSame(0, $other->fresh()->pda_binding_version);
    }

    public function test_first_connection_gets_a_full_window_even_if_migration_activity_timestamp_is_old(): void
    {
        $this->driver->forceFill(['pda_device_id' => null, 'pda_device_bound_at' => null, 'pda_last_active_at' => now()->subDay()])->save();
        $this->snapshot()->assertOk();
        $this->assertTrue(now()->equalTo($this->driver->fresh()->pda_last_active_at));
        $this->travel(29)->minutes();
        $this->snapshot()->assertOk();
        $this->assertSame(0, $this->driver->fresh()->pda_binding_version);
    }

    public function test_scheduler_runs_the_release_command_every_minute(): void
    {
        $event = collect(app(Schedule::class)->events())->first(fn ($event) => str_contains($event->command ?? '', 'pda:release-idle'));
        $this->assertNotNull($event);
        $this->assertSame('* * * * *', $event->expression);
        $this->assertTrue($event->withoutOverlapping);
    }
}
