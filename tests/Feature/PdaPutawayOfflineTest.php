<?php

namespace Tests\Feature;

use App\CageStatus;
use App\Filament\Pages\InboundWork;
use App\Filament\Pages\LogAktivitas;
use App\Filament\Pages\ScanPutaway;
use App\Models\ActivityLog;
use App\Models\Cage;
use App\Models\CageAsset;
use App\Models\Customer;
use App\Models\InboundOrder;
use App\Models\Location;
use App\Models\PalletType;
use App\Models\Product;
use App\Models\PutawayEvent;
use App\Models\Setting;
use App\Models\User;
use App\Services\FloorLaneService;
use App\Services\FloorLocationService;
use App\Services\LocationSuggestionService;
use App\Services\PdaPutawayService;
use App\Services\StackAccessibilityService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class PdaPutawayOfflineTest extends TestCase
{
    use RefreshDatabase;

    private User $driver;

    private Cage $cage;

    private Location $location;

    private string $device;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(now()->startOfSecond());
        $this->driver = User::factory()->create(['role' => 'forklift_driver', 'forklift_zone' => 'room']);
        $this->device = (string) Str::uuid();
        $customer = Customer::create(['kode' => 'OFF', 'nama' => 'Offline customer']);
        $product = Product::create(['customer_id' => $customer->id, 'kode' => 'OFF-SKU', 'deskripsi' => 'Uji offline', 'uom' => 'dus']);
        $pallet = PalletType::create(['nama' => 'Offline', 'tare_kg' => 20]);
        $asset = CageAsset::create(['kode' => 'OFF-0001', 'barcode' => 'BAR-OFF-0001', 'pallet_type_id' => $pallet->id]);
        $order = InboundOrder::create(['customer_id' => $customer->id, 'tanggal' => today()]);
        $this->location = Location::create(['kode' => '4-01-01', 'chamber' => '4', 'baris' => '01', 'kolom' => 1, 'kapasitas' => 3, 'status' => 'normal']);
        $this->cage = Cage::create(['cage_asset_id' => $asset->id, 'customer_id' => $customer->id, 'product_id' => $product->id,
            'inbound_id' => $order->id, 'pallet_type_id' => $pallet->id, 'jumlah_dus_awal' => 10, 'jumlah_dus_sisa' => 10,
            'gross_kg' => 120, 'tare_kg' => 20, 'net_kg' => 100, 'lot_no' => 'OFF', 'status' => CageStatus::PENDING,
            'stock_status' => 'Normal', 'tgl_masuk' => today(), 'planned_location_id' => $this->location->id, 'planned_location_code' => $this->location->kode]);
        $this->actingAs($this->driver);
    }

    private function claim(): array
    {
        return $this->postJson('/cold-storage/pda/api/putaway-claim', ['cage_id' => $this->cage->id, 'device_id' => $this->device])->assertOk()->json('data');
    }

    private function event(array $claim): array
    {
        return ['kind' => 'putaway', 'event_id' => (string) Str::uuid(), 'cage_id' => $this->cage->id,
            'device_id' => $this->device, 'claim_token' => $claim['claim_token'], 'location_id' => $claim['location_id'],
            'barcode' => $this->cage->barcode, 'location_code' => $claim['location'], 'occurred_at' => now()->toISOString()];
    }

    public function test_snapshot_distinguishes_unassigned_operator_from_empty_room_queue(): void
    {
        $legacy = User::factory()->create(['role' => 'forklift_driver', 'forklift_zone' => null]);
        $this->actingAs($legacy)->getJson('/cold-storage/pda/api?device_id='.$this->device)
            ->assertOk()->assertJsonPath('data.can_putaway', false)->assertJsonPath('data.putaway_tasks', []);
        $this->postJson('/cold-storage/pda/api/putaway-claim', ['device_id' => $this->device, 'cage_id' => $this->cage->id])->assertForbidden();
        $this->actingAs($this->driver)->getJson('/cold-storage/pda/api?device_id='.$this->device)
            ->assertOk()->assertJsonPath('data.can_putaway', true)->assertJsonPath('data.putaway_tasks.0.id', $this->cage->id);
        $this->cage->update(['status' => CageStatus::STORED]);
        $this->getJson('/cold-storage/pda/api?device_id='.$this->device)
            ->assertOk()->assertJsonPath('data.can_putaway', true)->assertJsonPath('data.putaway_tasks', []);
    }

    public function test_legacy_operator_without_zoned_accounts_retains_putaway_access(): void
    {
        $this->driver->update(['forklift_zone' => null]);
        $this->getJson('/cold-storage/pda/api?device_id='.$this->device)
            ->assertOk()->assertJsonPath('data.can_putaway', true)->assertJsonPath('data.putaway_tasks.0.id', $this->cage->id);
    }

    public function test_generic_workspace_contains_offline_putaway_ui_without_embedding_customer_records(): void
    {
        $this->followingRedirects()->get(route('pda.workspace'))->assertOk()
            ->assertSeeHtml('id="putaway-tasks"')->assertSeeHtml('id="putaway-form"')
            ->assertDontSeeHtml('id="putaway-transit-warning"')
            ->assertSeeHtml('data-pane="putaway"')->assertDontSee('Offline customer')->assertDontSee('wire:snapshot', false);
        $this->get(route('pda.worker'))->assertOk()->assertDontSee('/menus/putaway', false);
    }

    public function test_snapshot_shows_operator_without_leaking_other_device_token(): void
    {
        $claim = $this->claim();
        $this->assertTrue($claim['own']);
        $this->assertSame($claim['claim_token'], $this->claim()['claim_token']);
        $this->getJson('/cold-storage/pda/api?device_id='.$this->device)->assertOk()->assertJsonPath('data.putaway_tasks.0.claim_token', $claim['claim_token']);
        $this->getJson('/cold-storage/pda/api?device_id='.Str::uuid())->assertConflict()
            ->assertJsonPath('data.device_conflict', true)->assertJsonMissingPath('data.putaway_tasks');
        $this->postJson('/cold-storage/pda/api/putaway-claim', ['cage_id' => $this->cage->id, 'device_id' => (string) Str::uuid()])->assertConflict();
        $this->actingAs(User::factory()->create(['role' => 'forklift_driver', 'forklift_zone' => 'room']))
            ->postJson('/cold-storage/pda/api/putaway-claim', ['cage_id' => $this->cage->id, 'device_id' => $this->device])->assertUnprocessable();
    }

    public function test_second_operator_sees_who_is_processing_the_cage_on_both_pda_paths(): void
    {
        $claim = $this->claim();
        $other = User::factory()->create(['role' => 'forklift_driver', 'forklift_zone' => 'room']);
        $device = (string) Str::uuid();
        $message = "Cage {$this->cage->cage_id} sedang diproses oleh {$this->driver->name}.";

        $this->actingAs($other)
            ->postJson('/cold-storage/pda/api/putaway-claim', ['cage_id' => $this->cage->id, 'device_id' => $device])
            ->assertUnprocessable()->assertJsonPath('message', $message)
            ->assertJsonMissingPath('data.claim_token');
        $this->withSession(['pda_device_id' => $device]);
        Livewire::test(ScanPutaway::class)->call('scan', $this->cage->barcode)
            ->assertSet('step', 'cage')->assertSee($message)
            ->assertDispatched('scan-fed-back', status: 'error', message: $message);

        $this->assertSame($claim['claim_token'], $this->cage->fresh()->putaway_claim_token);
        $this->assertDatabaseCount('putaway_events', 0);
    }

    public function test_second_operator_sees_who_completed_putaway_and_cannot_save_again(): void
    {
        $event = $this->event($this->claim());
        $receipt = $this->postJson('/cold-storage/pda/api/putaway-sync', $event)->assertOk()->json('data');
        $this->postJson('/cold-storage/pda/api/putaway-sync', $event)->assertOk()->assertJsonPath('data', $receipt);

        $other = User::factory()->create(['role' => 'forklift_driver', 'forklift_zone' => 'room']);
        $device = (string) Str::uuid();
        $message = "Cage {$this->cage->cage_id} sudah diproses oleh {$this->driver->name}.";
        $this->actingAs($other)
            ->postJson('/cold-storage/pda/api/putaway-claim', ['cage_id' => $this->cage->id, 'device_id' => $device])
            ->assertUnprocessable()->assertJsonPath('message', $message);
        $this->postJson('/cold-storage/pda/api/putaway-sync', array_replace($event, [
            'event_id' => (string) Str::uuid(), 'device_id' => $device,
        ]))->assertUnprocessable()->assertJsonPath('message', $message.' Kiriman dicatat untuk rekonsiliasi Admin.')
            ->assertJsonPath('data.reconciliation_required', true);
        Livewire::test(ScanPutaway::class)->call('scan', $this->cage->barcode)
            ->assertSet('step', 'cage')->assertSee($message)
            ->assertDispatched('scan-fed-back', status: 'error', message: $message);

        $fresh = $this->cage->fresh();
        $this->assertSame(CageStatus::STORED, $fresh->status);
        $this->assertSame(1, $fresh->stack_position);
        $this->assertSame(10, $fresh->jumlah_dus_sisa);
        $this->assertDatabaseCount('putaway_events', 1);
        $this->assertSame(1, ActivityLog::where('aksi', 'putaway.scan')->where('record_id', $fresh->id)->count());
    }

    public function test_transit_warning_snapshot_uses_supervisor_limit_and_each_transit_start(): void
    {
        $this->actingAs(User::factory()->supervisor()->create());
        Setting::current()->update(['transit_warning_minutes' => 45]);
        $this->actingAs($this->driver);
        $this->cage->update(['created_at' => now()->subHours(2)]);
        $this->getJson('/cold-storage/pda/api?device_id='.$this->device)->assertOk()
            ->assertJsonPath('data.transit_warning_minutes', 45)
            ->assertJsonPath('data.putaway_tasks.0.transit_started_at', $this->cage->created_at->toISOString());

        $returnedAt = now()->subMinutes(5);
        $this->cage->update(['status' => CageStatus::PARTIAL, 'return_pending_at' => $returnedAt]);
        $this->getJson('/cold-storage/pda/api?device_id='.$this->device)->assertOk()
            ->assertJsonPath('data.putaway_tasks.0.returning', true)
            ->assertJsonPath('data.putaway_tasks.0.transit_started_at', $returnedAt->toISOString());
        $this->assertSame($returnedAt->toISOString(), $this->claim()['transit_started_at']);
    }

    public function test_delayed_sync_and_lost_receipt_retry_place_exactly_once(): void
    {
        $event = $this->event($this->claim());
        $this->travel(20)->minutes();
        $receipt = $this->postJson('/cold-storage/pda/api/putaway-sync', $event)->assertOk()->json('data');
        $this->postJson('/cold-storage/pda/api/putaway-sync', $event)->assertOk()->assertExactJson(['status' => 'success', 'data' => $receipt]);
        $fresh = $this->cage->fresh();
        $this->assertSame(CageStatus::STORED, $fresh->status);
        $this->assertSame(1, $fresh->stack_position);
        $this->assertSame(strtotime($event['occurred_at']), $fresh->placed_at->timestamp);
        $this->assertSame(now()->timestamp, strtotime($receipt['synced_at']));
        $this->assertNull($fresh->putaway_claim_token);
        $this->assertNull($fresh->putaway_device_id);
        $this->assertSame('100.00', $fresh->net_kg);
        $this->assertSame(1, PutawayEvent::count());
        $this->assertDatabaseCount('stock_movements', 0);
        $this->assertDatabaseHas('activity_logs', ['aksi' => 'putaway.pda_sync', 'record_id' => $fresh->id]);
        $this->postJson('/cold-storage/pda/api/putaway-sync', array_replace($event, ['barcode' => $fresh->cage_id]))->assertUnprocessable();
    }

    public function test_return_putaway_keeps_remaining_stock_and_previous_receipt_after_next_cycle(): void
    {
        $this->cage->update(['status' => CageStatus::PARTIAL, 'return_pending_at' => now(), 'jumlah_dus_sisa' => 4, 'net_kg' => 40]);
        $claim = $this->claim();
        $this->assertTrue($claim['returning']);
        $event = $this->event($claim);
        $receipt = $this->postJson('/cold-storage/pda/api/putaway-sync', $event)->assertOk()->json('data');
        $this->assertSame(CageStatus::PARTIAL, $this->cage->fresh()->status);
        $this->assertNull($this->cage->fresh()->return_pending_at);
        $this->assertSame(4, $this->cage->fresh()->jumlah_dus_sisa);
        $this->assertSame('40.00', $this->cage->fresh()->net_kg);
        $this->travel(20)->minutes();
        $this->cage->refresh()->update(['location_id' => null, 'return_pending_at' => now()]);
        $next = $this->claim();
        $this->postJson('/cold-storage/pda/api/putaway-sync', $event)->assertOk()->assertJsonPath('data.event_id', $receipt['event_id']);
        $this->assertSame($next['claim_token'], $this->cage->fresh()->putaway_claim_token);
        $this->assertNotNull($this->cage->fresh()->return_pending_at);
    }

    public function test_late_offline_putaway_is_listed_for_review_after_another_pda_places_the_cage(): void
    {
        $firstClaim = $this->claim();
        $late = $this->event($firstClaim);
        $supervisor = User::factory()->supervisor()->create();
        app(PdaPutawayService::class)->release($this->cage, $supervisor, 'Cage diperiksa dan tugas dialihkan', $firstClaim['claim_token']);

        $other = User::factory()->forkliftDriver()->create(['forklift_zone' => 'room']);
        $device = (string) Str::uuid();
        $this->actingAs($other);
        $claim = $this->postJson('/cold-storage/pda/api/putaway-claim', ['cage_id' => $this->cage->id, 'device_id' => $device])->assertOk()->json('data');
        $accepted = array_replace($this->event($claim), ['device_id' => $device]);
        $this->postJson('/cold-storage/pda/api/putaway-sync', $accepted)->assertOk();
        $placed = $this->cage->fresh()->getAttributes();
        $reason = "Cage {$this->cage->cage_id} sudah diproses oleh {$other->name}.";

        $this->actingAs($this->driver);
        foreach ([1, 2] as $attempt) {
            $this->postJson('/cold-storage/pda/api/putaway-sync', $late)->assertUnprocessable()
                ->assertJsonPath('data.reconciliation_required', true)
                ->assertJsonPath('message', $reason.' Kiriman dicatat untuk rekonsiliasi Admin.');
        }
        $entry = ActivityLog::where('aksi', 'pda.sync_conflict')->sole();
        $this->assertSame($late['event_id'], $entry->metadata['event_id']);
        $this->assertSame($this->driver->id, $entry->user_id);
        $this->assertSame($this->cage->id, $entry->record_id);
        $this->assertArrayNotHasKey('claim_token', $entry->metadata);
        $this->assertArrayNotHasKey('device_id', $entry->metadata);
        $this->assertSame($placed, $this->cage->fresh()->getAttributes());
        $this->assertSame($accepted['event_id'], PutawayEvent::sole()->event_id);
        $this->assertDatabaseCount('stock_movements', 0);

        $this->actingAs($supervisor);
        Livewire::test(LogAktivitas::class)->filterTable('aksi', 'pda.sync_conflict')
            ->assertCanSeeTableRecords([$entry])->assertSee('Rekonsiliasi PDA')->assertSee($reason);
    }

    public function test_sync_rejects_changed_stock_and_retains_claim_without_a_receipt(): void
    {
        $event = $this->event($this->claim());
        $this->cage->refresh()->update(['net_kg' => 90]);
        $this->postJson('/cold-storage/pda/api/putaway-sync', $event)->assertUnprocessable()->assertJsonPath('status', 'error');
        $this->assertDatabaseCount('putaway_events', 0);
        $this->assertSame(CageStatus::PENDING, $this->cage->fresh()->status);
        $this->assertNotNull($this->cage->fresh()->putaway_claim_token);
    }

    public function test_location_blocked_after_claim_rolls_back_both_placement_and_receipt(): void
    {
        $event = $this->event($this->claim());
        $this->location->update(['status' => 'blocked']);
        $this->postJson('/cold-storage/pda/api/putaway-sync', $event)->assertConflict();
        $this->assertDatabaseCount('putaway_events', 0);
        $this->assertNull($this->cage->fresh()->placed_at);
        $this->location->update(['status' => 'normal']);
        $this->postJson('/cold-storage/pda/api/putaway-sync', $event)->assertOk();
    }

    public function test_barcode_location_owner_and_clock_are_validated(): void
    {
        $event = $this->event($this->claim());
        foreach ([['barcode' => 'WRONG'], ['location_code' => 'WRONG'], ['location_id' => 9999], ['device_id' => (string) Str::uuid()],
            ['claim_token' => (string) Str::uuid()], ['occurred_at' => now()->subMinute()->toISOString()], ['occurred_at' => now()->addMinute()->toISOString()]] as $change) {
            $response = $this->postJson('/cold-storage/pda/api/putaway-sync', array_replace($event, $change));
            isset($change['device_id']) ? $response->assertConflict() : $response->assertUnprocessable();
        }
        $this->assertDatabaseCount('putaway_events', 0);
    }

    public function test_room_only_authorization_for_snapshot_and_all_putaway_actions(): void
    {
        $event = $this->event($this->claim());
        foreach (['dock', 'admin', 'supervisor', 'gate_security'] as $role) {
            $user = User::factory()->create(['role' => $role === 'dock' ? 'forklift_driver' : $role, 'forklift_zone' => $role === 'dock' ? 'dock' : null]);
            $this->actingAs($user);
            $this->postJson('/cold-storage/pda/api/putaway-claim', $event)->assertForbidden();
            $this->postJson('/cold-storage/pda/api/putaway-sync', $event)->assertForbidden();
            $this->postJson('/cold-storage/pda/api/putaway-cancel', $event + ['physical_not_placed' => true])->assertForbidden();
            if ($role !== 'gate_security') {
                $this->getJson('/cold-storage/pda/api?device_id='.$this->device)->assertOk()->assertJsonPath('data.putaway_tasks', []);
            }
        }
        $this->driver->update(['is_active' => false]);
        $this->actingAs($this->driver)->postJson('/cold-storage/pda/api/putaway-sync', $event)->assertUnauthorized();
    }

    public function test_online_putaway_cannot_steal_offline_claim(): void
    {
        $this->claim();
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('putaway-claimed');
        app(FloorLocationService::class)->place($this->cage->id, $this->location->id, $this->driver);
    }

    public function test_cancellation_requires_physical_confirmation_and_invalidates_old_events(): void
    {
        $event = $this->event($this->claim());
        $this->postJson('/cold-storage/pda/api/putaway-cancel', $event)->assertUnprocessable();
        $this->postJson('/cold-storage/pda/api/putaway-cancel', $event + ['physical_not_placed' => true])->assertOk();
        $this->assertNull($this->cage->fresh()->putaway_claim_token);
        $this->postJson('/cold-storage/pda/api/putaway-sync', $event)->assertUnprocessable();
        $this->assertNotSame($event['claim_token'], $this->claim()['claim_token']);
    }

    public function test_supervisor_release_requires_physical_confirmation_and_clears_all_offline_locks(): void
    {
        $claim = $this->claim();
        $event = $this->event($claim);
        $supervisor = User::factory()->supervisor()->create();
        $this->actingAs($supervisor);
        $component = Livewire::withQueryParams(['order' => $this->cage->inbound_id, 'cage' => $this->cage->id])
            ->test(InboundWork::class)->mountAction('releasePutaway')
            ->setActionData(['reason' => 'Operator berhenti dan kondisi fisik sudah diperiksa', 'physical_verified' => false])
            ->callMountedAction()->assertHasActionErrors(['physical_verified']);
        $this->assertSame($claim['claim_token'], $this->cage->fresh()->putaway_claim_token);
        $component->setActionData(['reason' => 'Operator berhenti dan kondisi fisik sudah diperiksa', 'physical_verified' => true])
            ->callMountedAction()->assertHasNoActionErrors();
        $fresh = $this->cage->fresh();
        foreach (['putaway_user_id', 'putaway_device_id', 'putaway_claim_token', 'putaway_claimed_at', 'putaway_snapshot_hash'] as $field) {
            $this->assertNull($fresh->$field);
        }
        $this->assertFalse($this->location->fresh()->hasOfflinePutaway());
        $this->assertDatabaseHas('activity_logs', ['aksi' => 'putaway.release', 'record_id' => $fresh->id, 'user_id' => $supervisor->id]);
        $this->actingAs($this->driver)->postJson('/cold-storage/pda/api/putaway-sync', $event)->assertUnprocessable();
        $this->assertDatabaseCount('putaway_events', 0);
        $this->assertNotSame($claim['claim_token'], $this->claim()['claim_token']);
    }

    public function test_stale_supervisor_release_cannot_clear_a_reassigned_claim(): void
    {
        $old = $this->claim();
        app(PdaPutawayService::class)->cancel($this->cage, $this->driver, $this->device, $old['claim_token']);
        $new = $this->claim();
        $supervisor = User::factory()->supervisor()->create();
        $this->actingAs($supervisor);
        try {
            app(PdaPutawayService::class)->release($this->cage, $supervisor, 'Periksa ulang kunci lama', $old['claim_token']);
            $this->fail('Old form must not release a new claim');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('putaway', $e->errors());
        }
        $this->assertSame($new['claim_token'], $this->cage->fresh()->putaway_claim_token);
    }

    public function test_admin_cannot_release_an_offline_claim(): void
    {
        $claim = $this->claim();
        $admin = User::factory()->admin()->create();
        $this->expectException(HttpException::class);
        app(PdaPutawayService::class)->release($this->cage, $admin, 'Tidak boleh mengambil alih', $claim['claim_token']);
    }

    public function test_unplanned_destination_is_reserved_and_not_shared_beyond_capacity(): void
    {
        Setting::current()->update(['max_stack_height' => 1]);
        $this->cage->update(['planned_location_id' => null, 'planned_location_code' => null]);
        $this->assertSame($this->location->id, $this->claim()['location_id']);
        $this->assertFalse($this->location->fresh()->canReceive());
    }

    public function test_snapshot_shows_the_online_suggestion_for_an_unplanned_cage_before_claim(): void
    {
        $this->cage->update(['planned_location_id' => null, 'planned_location_code' => null]);
        $this->actingAs(User::factory()->supervisor()->create());
        $online = Livewire::test(ScanPutaway::class)->get('pendingCages')->sole()['suggested'];
        $this->assertSame($this->location->id, $online->id);

        $this->actingAs($this->driver)->getJson('/cold-storage/pda/api?device_id='.$this->device)
            ->assertOk()
            ->assertJsonPath('data.putaway_tasks.0.location_id', $online->id)
            ->assertJsonPath('data.putaway_tasks.0.location', $online->kode)
            ->assertJsonPath('data.putaway_tasks.0.claimed', false);

        $this->assertNull($this->cage->fresh()->planned_location_id);
        $this->assertNull($this->cage->fresh()->putaway_claim_token);
        $this->assertSame($online->id, $this->claim()['location_id']);
    }

    public function test_snapshot_leaves_unplanned_destination_empty_if_no_location_is_available(): void
    {
        $this->cage->update(['planned_location_id' => null, 'planned_location_code' => null]);
        $this->location->update(['status' => 'blocked']);

        $this->getJson('/cold-storage/pda/api?device_id='.$this->device)
            ->assertOk()
            ->assertJsonPath('data.putaway_tasks.0.location', null)
            ->assertJsonPath('data.putaway_tasks.0.claimed', false);
    }

    public function test_prepared_offline_target_blocks_other_placement_and_access_to_existing_stack(): void
    {
        $asset = $this->cage->cageAsset->replicate();
        $asset->kode = 'OFF-OLD';
        $asset->barcode = 'BAR-OFF-OLD';
        $asset->save();
        $existing = $this->cage->replicate();
        $existing->cage_asset_id = $asset->id;
        $existing->status = CageStatus::STORED;
        $existing->location_id = $this->location->id;
        $existing->stack_position = 1;
        $existing->planned_location_id = null;
        $existing->save();
        $existing->refresh();
        $access = app(StackAccessibilityService::class);
        $this->assertTrue($access->isAccessible($existing, $access->buildStacks(collect([$existing]))));
        $event = $this->event($this->claim());
        $this->assertFalse($this->location->fresh()->canReceive());
        $this->assertFalse($access->isAccessible($existing, $access->buildStacks(collect([$existing]))));
        $this->assertFalse(Location::whereKey($this->location->id)->hasRoom()->exists());
        $this->postJson('/cold-storage/pda/api/putaway-sync', $event)->assertOk();
        $this->assertSame(2, $this->cage->fresh()->stack_position);
        $this->assertTrue($this->location->fresh()->canReceive());
    }

    public function test_front_offline_claim_prevents_new_reservations_behind_it(): void
    {
        $front = Location::create(['chamber' => '1', 'block' => 'A', 'lane' => 1, 'depth' => 1, 'kapasitas' => 1]);
        $this->cage->update(['planned_location_id' => $front->id, 'planned_location_code' => $front->kode]);
        $event = $this->event($this->claim());
        $rear = Location::create(['chamber' => '1', 'block' => 'A', 'lane' => 1, 'depth' => 2, 'kapasitas' => 1]);
        // A device prepared for a different lane cannot redirect its cage behind this claim.
        $other = new Cage(['customer_id' => $this->cage->customer_id, 'product_id' => $this->cage->product_id,
            'planned_location_id' => $this->location->id, 'putaway_claim_token' => (string) Str::uuid(), 'putaway_device_id' => (string) Str::uuid()]);
        $this->assertFalse(Location::whereKey($rear->id)->accessibleFromAisle($other)->exists());
        try {
            app(FloorLaneService::class)->assertDestination($rear, $other, 'planned_location_id');
            $this->fail('Petak belakang menerima reservasi setelah petak depan dikunci PDA.');
        } catch (ValidationException $error) {
            $this->assertStringContainsString('offline', $error->getMessage());
        }
        $this->postJson('/cold-storage/pda/api/putaway-sync', $event)->assertOk();
        $this->assertSame($front->id, $this->cage->fresh()->location_id);
    }

    public function test_pda_retargets_an_unclaimed_front_label_and_syncs_at_the_back(): void
    {
        $front = Location::create(['chamber' => '1', 'block' => 'A', 'lane' => 1, 'depth' => 1]);
        $back = Location::create(['chamber' => '1', 'block' => 'A', 'lane' => 1, 'depth' => 2]);
        $this->cage->update(['planned_location_id' => $front->id, 'planned_location_code' => $front->kode]);

        $this->getJson('/cold-storage/pda/api?device_id='.$this->device)
            ->assertOk()->assertJsonPath('data.putaway_tasks.0.location', $back->kode);
        $claim = $this->claim();
        $this->assertSame($back->kode, $claim['location']);
        $this->assertSame($back->id, $this->cage->fresh()->planned_location_id);
        $event = $this->event($claim);
        $candidate = new Cage(['customer_id' => $this->cage->customer_id, 'product_id' => $this->cage->product_id]);
        $this->assertNotSame($front->id, app(LocationSuggestionService::class)->suggest($candidate)?->id);
        $this->assertFalse(Location::whereKey($front->id)->rearFirstFor($candidate)->exists());
        $this->postJson('/cold-storage/pda/api/putaway-sync', $event)->assertOk()->assertJsonPath('data.location_id', $back->id);
        $this->assertSame($back->id, $this->cage->fresh()->location_id);
        $this->assertSame($back->id, app(LocationSuggestionService::class)->suggest($candidate)?->id);
    }

    public function test_front_placement_waits_for_pending_rear_and_then_retries_successfully(): void
    {
        Setting::current()->update(['max_stack_height' => 1]);
        $front = Location::create(['chamber' => '1', 'block' => 'A', 'lane' => 1, 'depth' => 1, 'position_number' => 1, 'kapasitas' => 1]);
        $rear = Location::create(['chamber' => '1', 'block' => 'A', 'lane' => 1, 'depth' => 2, 'position_number' => 2, 'kapasitas' => 1]);
        $this->cage->update(['planned_location_id' => $front->id, 'planned_location_code' => $front->kode]);
        $asset = $this->cage->cageAsset->replicate();
        $asset->kode = 'OFF-0002';
        $asset->barcode = 'BAR-OFF-0002';
        $asset->save();
        $back = $this->cage->replicate();
        $back->cage_asset_id = $asset->id;
        $back->planned_location_id = $rear->id;
        $back->planned_location_code = $rear->kode;
        $back->save();
        $back->refresh();
        $service = app(PdaPutawayService::class);
        $rearClaim = $service->claim($back, $this->driver, $this->device);
        $claim = $this->claim();
        $this->assertSame([$back->id], $claim['dependencies']);
        $event = $this->event($claim);
        $this->postJson('/cold-storage/pda/api/putaway-sync', $event)->assertUnprocessable();
        $rearEvent = array_replace($event, ['event_id' => (string) Str::uuid(), 'cage_id' => $back->id, 'claim_token' => $rearClaim['claim_token'], 'location_id' => $rear->id, 'location_code' => $rear->kode, 'barcode' => $back->barcode]);
        $this->postJson('/cold-storage/pda/api/putaway-sync', $rearEvent)->assertOk();
        $this->postJson('/cold-storage/pda/api/putaway-sync', $event)->assertOk();
    }
}
