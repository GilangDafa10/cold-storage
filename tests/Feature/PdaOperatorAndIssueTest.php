<?php

namespace Tests\Feature;

use App\CageStatus;
use App\Filament\Pages\PickList;
use App\Filament\Resources\UserResource\Pages\EditUser;
use App\Models\Cage;
use App\Models\CageAsset;
use App\Models\Customer;
use App\Models\InboundOrder;
use App\Models\OutboundLine;
use App\Models\OutboundOrder;
use App\Models\PalletType;
use App\Models\Pick;
use App\Models\PickIssue;
use App\Models\Product;
use App\Models\StockMovement;
use App\Models\User;
use App\Services\FifoService;
use App\Services\PartialPickService;
use App\Services\PdaPickService;
use App\Services\PickOverrideService;
use App\UserRole;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class PdaOperatorAndIssueTest extends TestCase
{
    use RefreshDatabase;

    private function fixture(): array
    {
        $this->travelTo(now()->startOfSecond());
        $user = User::factory()->forkliftDriver()->create();
        $this->actingAs($user);
        $customer = Customer::create(['kode' => 'ISSUE', 'nama' => 'Customer QA']);
        $product = Product::create(['customer_id' => $customer->id, 'kode' => 'SKU', 'deskripsi' => 'QA', 'uom' => 'dus']);
        $pallet = PalletType::create(['nama' => 'QA', 'tare_kg' => 20]);
        $asset = CageAsset::create(['kode' => 'A-0001', 'barcode' => 'A-0001', 'pallet_type_id' => $pallet->id]);
        $in = InboundOrder::create(['customer_id' => $customer->id, 'tanggal' => today()]);
        $cage = Cage::create(['cage_asset_id' => $asset->id, 'customer_id' => $customer->id, 'product_id' => $product->id, 'inbound_id' => $in->id, 'pallet_type_id' => $pallet->id, 'jumlah_dus_awal' => 10, 'jumlah_dus_sisa' => 10, 'gross_kg' => 120, 'tare_kg' => 20, 'net_kg' => 100, 'lot_no' => 'QA', 'status' => CageStatus::STORED, 'stock_status' => 'Normal', 'tgl_masuk' => today()]);
        $order = OutboundOrder::create(['customer_id' => $customer->id, 'tanggal' => today(), 'status' => 'proses']);
        $line = OutboundLine::create(['outbound_id' => $order->id, 'product_id' => $product->id, 'qty_diminta' => 10, 'uom' => 'dus']);
        $pick = Pick::create(['outbound_id' => $order->id, 'outbound_line_id' => $line->id, 'cage_id' => $cage->id, 'dus_rencana' => 10]);
        $device = (string) Str::uuid();
        $task = app(PdaPickService::class)->claim($pick, $user, $device);
        $event = ['device_id' => $device, 'event_id' => (string) Str::uuid(), 'pick_id' => $pick->id, 'claim_token' => $task['claim_token'], 'reason' => 'Cage terhalang barang lain, belum diambil', 'occurred_at' => now()->utc()->toIso8601String()];

        return [$user, $pick, $event];
    }

    public function test_pin_authenticates_personal_active_forklift_account_and_never_flashes_pin(): void
    {
        $user = User::factory()->forkliftDriver()->create(['username' => 'driver-one', 'pda_pin' => '123456']);
        $this->assertTrue(Hash::check('123456', $user->pda_pin));
        $this->assertArrayNotHasKey('pda_pin', $user->toArray());
        $this->post('/cold-storage/pda/login', ['username' => $user->username, 'pin' => '999999'])
            ->assertSessionHasErrors('pin')->assertSessionMissing('_old_input.pin');
        $this->assertGuest();
        $this->post('/cold-storage/pda/login', ['username' => ' DRIVER-ONE ', 'pin' => '123456'])
            ->assertRedirect(UserRole::FORKLIFT_DRIVER->portalUrl());
        $this->assertAuthenticatedAs($user);
        $this->assertSame(960, config('session.lifetime'));
    }

    public function test_pin_rejects_disabled_non_forklift_and_accounts_without_pin(): void
    {
        foreach ([['role' => 'admin'], ['role' => 'supervisor'], ['role' => 'gate_security'], ['role' => 'forklift_driver', 'is_active' => false], ['role' => 'forklift_driver', 'pda_pin' => null]] as $attributes) {
            $user = User::factory()->create(array_merge(['pda_pin' => '123456'], $attributes));
            $this->post('/cold-storage/pda/login', ['username' => $user->username, 'pin' => '123456'])->assertSessionHasErrors('pin');
            $this->assertGuest();
        }
    }

    public function test_pin_attempts_are_rate_limited(): void
    {
        $user = User::factory()->forkliftDriver()->create(['pda_pin' => '123456']);
        for ($i = 0; $i < 5; $i++) {
            $this->post('/cold-storage/pda/login', ['username' => $user->username, 'pin' => '999999'])->assertSessionHasErrors('pin');
        }
        $this->post('/cold-storage/pda/login', ['username' => $user->username, 'pin' => '123456'])
            ->assertSessionHasErrors(['pin' => 'Terlalu banyak percobaan. Tunggu satu menit lalu coba kembali.']);
        $this->assertGuest();
    }

    public function test_supervisor_can_set_pin_but_blank_edit_keeps_existing_hash(): void
    {
        $this->actingAs(User::factory()->supervisor()->create());
        $user = User::factory()->forkliftDriver()->create();
        Livewire::test(EditUser::class, ['record' => $user->id])->fillForm(['pda_pin' => '654321'])->call('save')->assertHasNoFormErrors();
        $hash = $user->fresh()->pda_pin;
        $this->assertTrue(Hash::check('654321', $hash));
        Livewire::test(EditUser::class, ['record' => $user->id])->fillForm(['pda_pin' => ''])->call('save')->assertHasNoFormErrors();
        $this->assertSame($hash, $user->fresh()->pda_pin);
        $this->actingAs(User::factory()->admin()->create());
        Livewire::test(EditUser::class, ['record' => $user->id])->assertForbidden();
    }

    public function test_report_retries_record_once_without_picking_and_hold_task_until_admin_resolution(): void
    {
        [$user, $pick, $event] = $this->fixture();
        $first = $this->postJson('/cold-storage/pda/api/report', $event)->assertOk()->json('data');
        $this->assertSame($first, $this->postJson('/cold-storage/pda/api/report', $event)->assertOk()->json('data'));
        $issue = PickIssue::firstOrFail();
        $this->assertSame(1, PickIssue::count());
        $this->assertSame($user->id, $issue->user_id);
        $this->assertSame($event['reason'], $issue->reason);
        $this->assertSame(now()->format('Y-m-d H:i:s'), $issue->occurred_at->format('Y-m-d H:i:s'));
        $this->assertNull($pick->fresh()->picked_at);
        $this->assertNull($pick->fresh()->pda_device_id);
        $this->assertEquals(10, $pick->cage->fresh()->jumlah_dus_sisa);
        $this->assertSame(0, StockMovement::count());
        $this->postJson('/cold-storage/pda/api/claim', ['device_id' => $event['device_id'], 'pick_id' => $pick->id])->assertStatus(422);
        try {
            app(PartialPickService::class)->execute($pick, 10, null, $user);
            $this->fail('Reported task cannot be picked');
        } catch (\RuntimeException $e) {
            $this->assertSame('pick-reported', $e->getMessage());
        }
        $this->actingAs($admin = User::factory()->admin()->create());
        Livewire::test(PickList::class)->set('outboundOrderId', $pick->outbound_id)->assertSee($event['reason']);
        app(PdaPickService::class)->resolveIssue($pick, $admin, 'Akses fisik sudah diperiksa, cage dapat diambil');
        $this->assertSame($admin->id, $issue->fresh()->resolved_by);
        $this->assertNotNull($issue->fresh()->resolved_at);
        $this->actingAs($user);
        $this->postJson('/cold-storage/pda/api/claim', ['device_id' => $event['device_id'], 'pick_id' => $pick->id])->assertOk();
    }

    public function test_report_rejects_other_operator_changed_payload_or_invalid_reason_and_time(): void
    {
        [$user, $pick, $event] = $this->fixture();
        $this->actingAs(User::factory()->forkliftDriver()->create());
        $this->postJson('/cold-storage/pda/api/report', $event)->assertStatus(422);
        $this->actingAs($user);
        foreach ([['reason' => '     '], ['occurred_at' => now()->subHour()->toIso8601String()], ['occurred_at' => now()->addHour()->toIso8601String()]] as $change) {
            $this->postJson('/cold-storage/pda/api/report', array_merge($event, $change))->assertStatus(422);
        }
        $this->assertSame(0, PickIssue::count());
        $this->postJson('/cold-storage/pda/api/report', $event)->assertOk();
        $this->postJson('/cold-storage/pda/api/report', array_merge($event, ['reason' => 'Alasan diubah pada retry']))->assertStatus(422);
        $this->assertSame(1, PickIssue::count());
    }

    public function test_logout_ends_session_with_active_claim_and_preserves_ownership_for_resume(): void
    {
        [$user, $pick, $event] = $this->fixture();
        $before = $pick->fresh()->getAttributes();
        $sessionId = session()->getId();
        $token = session()->token();

        $this->postJson('/cold-storage/pda/api/handover', ['device_id' => $event['device_id']])
            ->assertOk()->assertJsonPath('data.login_url', UserRole::FORKLIFT_DRIVER->portalUrl());
        $this->assertGuest();
        $this->assertNotSame($sessionId, session()->getId());
        $this->assertNotSame($token, session()->token());
        $this->assertSame($before, $pick->fresh()->getAttributes());
        $this->assertSame(0, StockMovement::count());

        $other = User::factory()->forkliftDriver()->create();
        $this->actingAs($other)->postJson('/cold-storage/pda/api/report', $event)->assertStatus(422);
        $this->postJson('/cold-storage/pda/api/claim', [
            'device_id' => $event['device_id'], 'pick_id' => $pick->id,
        ])->assertStatus(422);
        $this->assertSame($before, $pick->fresh()->getAttributes());
        $this->assertSame(0, PickIssue::count());

        $this->actingAs($user)->postJson('/cold-storage/pda/api/report', $event)->assertOk();
        $this->assertSame($user->id, PickIssue::firstOrFail()->user_id);
    }

    public function test_admin_override_resolves_report_and_forklift_cannot_override(): void
    {
        [$user, $pick, $event] = $this->fixture();
        $this->postJson('/cold-storage/pda/api/report', $event)->assertOk();
        $asset = CageAsset::create(['kode' => 'B-0001', 'barcode' => 'B-0001', 'pallet_type_id' => $pick->cage->pallet_type_id]);
        $candidate = $pick->cage->replicate();
        $candidate->cage_asset_id = $asset->id;
        $candidate->save();
        try {
            app(PickOverrideService::class)->replace($pick, $candidate->id, 'Penggantian sesuai laporan');
            $this->fail('Forklift cannot override');
        } catch (HttpException $e) {
            $this->assertSame(403, $e->getStatusCode());
        }
        $this->actingAs($admin = User::factory()->admin()->create());
        app(PickOverrideService::class)->replace($pick, $candidate->id, 'Ganti cage yang terhalang sesuai laporan');
        $this->assertSame($candidate->id, $pick->fresh()->cage_id);
        $this->assertSame($admin->id, PickIssue::firstOrFail()->resolved_by);
        $this->assertNotNull(PickIssue::firstOrFail()->resolved_at);
        $this->assertSame(0, StockMovement::count());
    }

    public function test_generation_cannot_erase_unresolved_report(): void
    {
        [$user, $pick, $event] = $this->fixture();
        $this->postJson('/cold-storage/pda/api/report', $event)->assertOk();
        $this->actingAs(User::factory()->admin()->create());
        try {
            app(FifoService::class)->generatePickList($pick->outboundOrder);
            $this->fail('Pending issue must be handled first');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('outboundOrderId', $e->errors());
        }
        $this->assertModelExists($pick);
        $this->assertSame(1, PickIssue::count());
    }

    public function test_lost_report_receipt_can_be_retried_after_resolved_pick_is_regenerated(): void
    {
        [$user, $pick, $event] = $this->fixture();
        $first = $this->postJson('/cold-storage/pda/api/report', $event)->assertOk()->json('data');
        $this->actingAs($admin = User::factory()->admin()->create());
        app(PdaPickService::class)->resolveIssue($pick, $admin, 'Laporan diperiksa sebelum susun ulang');
        $pick->delete();
        $this->actingAs($user);
        $this->assertSame($first, $this->postJson('/cold-storage/pda/api/report', $event)->assertOk()->json('data'));
        $this->assertSame(1, PickIssue::count());
        $this->assertSame('A-0001', PickIssue::firstOrFail()->cage_code);
    }
}
