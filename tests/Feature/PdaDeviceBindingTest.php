<?php

namespace Tests\Feature;

use App\CageStatus;
use App\Filament\Pages\Auth\Login;
use App\Filament\Resources\UserResource\Pages\ListUsers;
use App\Livewire\Pda\Putaway;
use App\Models\Cage;
use App\Models\CageAsset;
use App\Models\Customer;
use App\Models\InboundOrder;
use App\Models\Location;
use App\Models\PalletType;
use App\Models\Product;
use App\Models\User;
use App\Services\PdaDeviceService;
use App\Services\PdaPutawayService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class PdaDeviceBindingTest extends TestCase
{
    use RefreshDatabase;

    private User $driver;

    private string $device;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->driver = User::factory()->forkliftDriver()->create(['forklift_zone' => 'room', 'password' => 'device-test-password', 'pda_pin' => '012345']);
        $this->device = (string) Str::uuid();
        $this->actingAs($this->driver);
    }

    private function connect(?string $device = null)
    {
        return $this->getJson('/cold-storage/pda/api?device_id='.($device ?? $this->device));
    }

    private function cage(): Cage
    {
        $n = CageAsset::count() + 1;
        $customer = Customer::firstOrCreate(['kode' => 'DEVICE'], ['nama' => 'PT PDA Tunggal']);
        $product = Product::firstOrCreate(['customer_id' => $customer->id, 'kode' => 'DEVICE-SKU'], ['deskripsi' => 'Uji PDA', 'uom' => 'kg']);
        $pallet = PalletType::firstOrCreate(['nama' => 'PDA'], ['tare_kg' => 15]);
        $asset = CageAsset::create(['kode' => 'PDA-'.$n, 'barcode' => 'PDA-'.$n, 'pallet_type_id' => $pallet->id]);
        $location = Location::create(['kode' => '4-01-'.sprintf('%02d', $n), 'chamber' => '4', 'baris' => '01', 'kolom' => $n, 'kapasitas' => 5]);
        $order = InboundOrder::create(['customer_id' => $customer->id, 'tanggal' => today()]);

        return Cage::create(['cage_asset_id' => $asset->id, 'inbound_id' => $order->id, 'customer_id' => $customer->id, 'product_id' => $product->id,
            'pallet_type_id' => $pallet->id, 'gross_kg' => 40, 'tare_kg' => 15, 'net_kg' => 25, 'status' => CageStatus::PENDING,
            'lot_no' => 'PDA', 'tgl_masuk' => today(), 'planned_location_id' => $location->id, 'planned_location_code' => $location->kode]);
    }

    public function test_first_connection_binds_one_device_and_other_device_cannot_read_or_mutate_tasks(): void
    {
        $this->connect()->assertOk();
        $this->assertSame($this->device, $this->driver->fresh()->pda_device_id);
        $this->connect()->assertOk();
        $other = (string) Str::uuid();
        $this->connect($other)->assertConflict()->assertJsonPath('data.device_conflict', true)->assertJsonMissingPath('data.tasks');
        $this->postJson('/cold-storage/pda/api/putaway-claim', ['device_id' => $other, 'cage_id' => 999])->assertConflict();
        $this->assertSame($this->device, $this->driver->fresh()->pda_device_id);
        $this->assertArrayNotHasKey('pda_device_id', $this->driver->fresh()->toArray());
    }

    public function test_existing_offline_claim_selects_its_original_pda_without_changing_any_claim(): void
    {
        $cage = $this->cage();
        app(PdaPutawayService::class)->claim($cage, $this->driver, $this->device);
        $before = $cage->fresh()->getAttributes();
        $this->connect((string) Str::uuid())->assertConflict();
        $this->assertNull($this->driver->fresh()->pda_device_id);
        $this->connect()->assertOk()->assertJsonPath('data.putaway_tasks.0.own', true);
        $this->assertSame($before, $cage->fresh()->getAttributes());
    }

    public function test_password_and_pin_login_reject_another_browser_but_accept_the_bound_browser(): void
    {
        $this->connect()->assertOk();
        auth()->logout();
        foreach (['device-test-password', '012345'] as $secret) {
            Livewire::test(Login::class)->fillForm(['username' => $this->driver->username, 'password' => $secret])
                ->call('authenticate')->assertHasErrors(['data.username']);
            $this->assertGuest();
        }
        Livewire::withCookies([PdaDeviceService::COOKIE => $this->device])->test(Login::class)
            ->fillForm(['username' => $this->driver->username, 'password' => '012345'])
            ->call('authenticate')->assertHasNoFormErrors();
        $this->assertAuthenticatedAs($this->driver);
    }

    public function test_login_recovers_device_from_browser_storage_without_cookie_but_still_checks_credentials(): void
    {
        $this->connect()->assertOk();
        auth()->logout();
        Livewire::test(Login::class)->fillForm(['username' => $this->driver->username, 'password' => 'wrong'])
            ->call('authenticate', $this->device)->assertHasErrors(['data.username']);
        $this->assertGuest();
        Livewire::test(Login::class)->fillForm(['username' => $this->driver->username, 'password' => '012345'])
            ->call('authenticate', (string) Str::uuid())->assertHasErrors(['data.username']);
        $this->assertGuest();
        Livewire::test(Login::class)->fillForm(['username' => $this->driver->username, 'password' => '012345'])
            ->call('authenticate', $this->device)->assertHasNoFormErrors();
        $this->assertAuthenticatedAs($this->driver);
    }

    public function test_online_picker_does_not_auto_claim_and_uses_the_same_pda_claim(): void
    {
        $cage = $this->cage();
        $this->connect()->assertOk();
        $page = Livewire::test(Putaway::class);
        $this->assertNull($cage->fresh()->putaway_claim_token);
        $page->call('scan', $cage->cage_id)->assertSet('scannedCageId', $cage->id);
        $claimed = $cage->fresh();
        $this->assertSame($this->device, $claimed->putaway_device_id);
        $this->connect()->assertOk()->assertJsonPath('data.putaway_tasks.0.own', true);
        $token = $claimed->putaway_claim_token;
        Livewire::test(Putaway::class)->call('scan', $cage->cage_id);
        $this->assertSame($token, $cage->fresh()->putaway_claim_token);
        $page->call('restartPutaway');
        $this->assertNull($cage->fresh()->putaway_claim_token);
    }

    public function test_online_picker_preserves_an_already_prepared_offline_claim(): void
    {
        $cage = $this->cage();
        $this->connect()->assertOk();
        app(PdaPutawayService::class)->claim($cage, $this->driver, $this->device);
        $before = $cage->fresh()->getAttributes();
        Livewire::test(Putaway::class)->call('scan', $cage->cage_id);
        $this->assertSame($before, $cage->fresh()->getAttributes());
    }

    public static function placementEntryPoints(): array
    {
        return ['online selection' => [false], 'PDA preparation' => [true]];
    }

    #[DataProvider('placementEntryPoints')]
    public function test_unavailable_planned_location_has_the_same_fallback_on_both_pda_screens(bool $prepareFirst): void
    {
        $cage = $this->cage();
        $original = $cage->plannedLocation;
        $fallback = Location::create(['kode' => '4-01-02', 'chamber' => '4', 'baris' => '01', 'kolom' => 2, 'kapasitas' => 5]);
        $original->update(['status' => 'blocked']);

        $this->connect()->assertOk()->assertJsonPath('data.putaway_tasks.0.location', $fallback->kode)
            ->assertJsonPath('data.putaway_tasks.0.claimed', false);
        $this->assertSame($original->id, $cage->fresh()->planned_location_id);
        if ($prepareFirst) {
            $this->postJson('/cold-storage/pda/api/putaway-claim', ['cage_id' => $cage->id, 'device_id' => $this->device])
                ->assertOk()->assertJsonPath('data.location_id', $fallback->id);
        }

        $page = Livewire::test(Putaway::class);
        $this->assertSame($fallback->id, $page->instance()->pendingCages->first()['suggested']->id);
        $page->call('scan', $cage->cage_id)->assertSet('suggestedLocationId', $fallback->id);
        $this->connect()->assertOk()->assertJsonPath('data.putaway_tasks.0.location', $fallback->kode);
        $this->assertSame($fallback->id, $cage->fresh()->planned_location_id);
        $this->assertNull($cage->fresh()->location_id);
    }

    public function test_both_pda_screens_preserve_a_reserved_destination_when_it_becomes_blocked(): void
    {
        $cage = $this->cage();
        $original = $cage->plannedLocation;
        $fallback = Location::create(['kode' => '4-01-02', 'chamber' => '4', 'baris' => '01', 'kolom' => 2, 'kapasitas' => 5]);
        $this->connect()->assertOk();
        $claim = app(PdaPutawayService::class)->claim($cage, $this->driver, $this->device);
        $original->update(['status' => 'blocked']);

        $this->connect()->assertOk()->assertJsonPath('data.putaway_tasks.0.location', $original->kode);
        $page = Livewire::test(Putaway::class);
        $this->assertSame($original->id, $page->instance()->pendingCages->first()['suggested']->id);
        $page->call('scan', $cage->cage_id)->assertSet('suggestedLocationId', $original->id)->assertSet('step', 'location')
            ->call('pickLocation', $fallback->id)->call('savePutaway')->assertSet('status', 'error')
            ->assertSet('message', 'Alasan perubahan lokasi wajib dipilih sebelum menyimpan.');
        $this->assertSame($claim['claim_token'], $cage->fresh()->putaway_claim_token);
        $this->assertSame($original->id, $cage->fresh()->planned_location_id);
        $this->assertNull($cage->fresh()->location_id);
    }

    public function test_online_menu_requires_the_bound_device_session_and_rejects_a_forged_session(): void
    {
        $this->get('/cold-storage/pda/menus/putaway')->assertForbidden();
        $this->connect()->assertOk();
        $this->get('/cold-storage/pda/menus/putaway')->assertOk();
        $this->withSession(['pda_device_id' => (string) Str::uuid()])->get('/cold-storage/pda/menus/putaway')->assertForbidden();
    }

    public function test_regular_logout_keeps_binding_and_claims_and_allows_logout_from_a_blocked_browser(): void
    {
        $cage = $this->cage();
        $this->connect()->assertOk();
        app(PdaPutawayService::class)->claim($cage, $this->driver, $this->device);
        $before = $cage->fresh()->getAttributes();
        $this->postJson('/cold-storage/pda/api/handover', ['device_id' => (string) Str::uuid()])->assertOk();
        $this->assertGuest();
        $this->assertSame($this->device, $this->driver->fresh()->pda_device_id);
        $this->assertSame($before, $cage->fresh()->getAttributes());
    }

    public function test_clean_logout_releases_the_pda_and_another_browser_can_login_and_connect(): void
    {
        $this->connect()->assertOk();
        $this->postJson('/cold-storage/pda/api/handover', ['device_id' => $this->device, 'queue_empty' => true])
            ->assertOk()->assertJsonPath('data.pda_released', true)->assertJsonPath('data.pda_retained', false);
        $this->assertGuest();
        $this->assertNull($this->driver->fresh()->pda_device_id);
        $this->assertSame(1, $this->driver->fresh()->pda_binding_version);
        $this->get(route('cold-storage.login'))->assertOk()->assertSee('Akun dapat digunakan pada PDA lain.');
        Livewire::test(Login::class)->fillForm(['username' => $this->driver->username, 'password' => '012345'])
            ->call('authenticate')->assertHasNoFormErrors();
        $other = (string) Str::uuid();
        $this->connect($other)->assertOk();
        $this->assertSame($other, $this->driver->fresh()->pda_device_id);
        $this->connect()->assertConflict();
    }

    public function test_logout_keeps_binding_when_local_queue_is_pending_or_unverified(): void
    {
        foreach ([['queue_empty' => false], []] as $payload) {
            $this->actingAs($this->driver->fresh());
            $this->connect()->assertOk();
            $this->postJson('/cold-storage/pda/api/handover', ['device_id' => $this->device] + $payload)
                ->assertOk()->assertJsonPath('data.pda_released', false)->assertJsonPath('data.pda_retained', true);
            $this->assertGuest();
            $this->assertSame($this->device, $this->driver->fresh()->pda_device_id);
            $this->assertSame(0, $this->driver->fresh()->pda_binding_version);
        }
    }

    public function test_logout_with_empty_queue_still_preserves_an_active_putaway_claim_and_explains_it(): void
    {
        $cage = $this->cage();
        $this->connect()->assertOk();
        app(PdaPutawayService::class)->claim($cage, $this->driver, $this->device);
        $before = $cage->fresh()->getAttributes();
        $this->postJson('/cold-storage/pda/api/handover', ['device_id' => $this->device, 'queue_empty' => true])
            ->assertOk()->assertJsonPath('data.pda_retained', true);
        $this->assertGuest();
        $this->assertSame($this->device, $this->driver->fresh()->pda_device_id);
        $this->assertSame($before, $cage->fresh()->getAttributes());
        $this->get(route('cold-storage.login'))->assertOk()->assertSee('Akun tetap terikat ke PDA asal.');
    }

    public function test_logout_from_another_browser_cannot_release_an_idle_owner_pda(): void
    {
        $this->connect()->assertOk();
        $this->postJson('/cold-storage/pda/api/handover', ['device_id' => (string) Str::uuid(), 'queue_empty' => true])
            ->assertOk()->assertJsonPath('data.pda_retained', true);
        $this->assertGuest();
        $this->assertSame($this->device, $this->driver->fresh()->pda_device_id);
    }

    public function test_device_replacement_refuses_active_tasks_then_invalidates_old_sessions(): void
    {
        $cage = $this->cage();
        $this->connect()->assertOk();
        $claim = app(PdaPutawayService::class)->claim($cage, $this->driver, $this->device);
        $this->postJson('/cold-storage/pda/api/device-release', ['device_id' => $this->device, 'queue_empty' => true])->assertConflict();
        $this->assertNotNull($cage->fresh()->putaway_claim_token);
        app(PdaPutawayService::class)->cancel($cage->fresh(), $this->driver, $this->device, $claim['claim_token']);
        $this->postJson('/cold-storage/pda/api/device-release', ['device_id' => $this->device, 'queue_empty' => true])->assertOk();
        $this->assertGuest();
        $this->assertNull($this->driver->fresh()->pda_device_id);
        $this->actingAs($this->driver->fresh());
        $this->withSession(['pda_binding_version' => 0]);
        $this->connect()->assertConflict();
        $this->withSession(['pda_binding_version' => 1]);
        $other = (string) Str::uuid();
        $this->connect($other)->assertOk();
        $this->connect()->assertConflict();
        $this->assertSame($other, $this->driver->fresh()->pda_device_id);
    }

    public function test_supervisor_release_is_guarded_and_cannot_be_called_by_admin(): void
    {
        $this->connect()->assertOk();
        $supervisor = User::factory()->supervisor()->create();
        $admin = User::factory()->admin()->create();
        try {
            app(PdaDeviceService::class)->release($this->driver, $admin, $this->device, 'Ganti perangkat operator');
            $this->fail('Admin released the PDA');
        } catch (HttpException $error) {
            $this->assertSame(403, $error->getStatusCode());
        }
        $this->actingAs($supervisor);
        Livewire::test(ListUsers::class)->callTableAction('releasePda', $this->driver->fresh(), data: [
            'expected_device' => $this->device, 'reason' => 'PDA rusak, hasil telah disinkronkan', 'verified' => true,
        ])->assertHasNoTableActionErrors();
        $this->assertNull($this->driver->fresh()->pda_device_id);
        $this->assertDatabaseHas('activity_logs', ['aksi' => 'pda.device_released', 'record_id' => $this->driver->id]);
    }

    public function test_conflicting_legacy_pdas_are_never_silently_adopted_or_released(): void
    {
        $first = $this->cage();
        $second = $this->cage();
        app(PdaPutawayService::class)->claim($first, $this->driver, $this->device);
        app(PdaPutawayService::class)->claim($second, $this->driver, (string) Str::uuid());
        $before = [$first->fresh()->getAttributes(), $second->fresh()->getAttributes()];
        $this->connect()->assertConflict();
        $this->assertNull($this->driver->fresh()->pda_device_id);
        $this->assertSame($before, [$first->fresh()->getAttributes(), $second->fresh()->getAttributes()]);
    }

    public function test_back_office_accounts_are_not_bound_to_one_pda(): void
    {
        $admin = User::factory()->admin()->create();
        $this->actingAs($admin);
        $this->connect()->assertOk();
        $this->connect((string) Str::uuid())->assertOk();
        $this->assertNull($admin->fresh()->pda_device_id);
    }
}
