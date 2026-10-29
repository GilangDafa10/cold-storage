<?php

namespace Tests\Feature;

use App\Filament\Pages\Auth\Login;
use App\Models\User;
use App\Session\PdaDatabaseSessionHandler;
use App\UserRole;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\TestCase;

class PdaSessionTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(now()->startOfSecond());
        config(['session.standard_lifetime' => 120, 'session.lifetime' => 120, 'session.pda_lifetime' => 960]);
    }

    private function sessionRow(?User $user, int $hours): string
    {
        $id = Str::random(40);
        DB::table('sessions')->insert([
            'id' => $id, 'user_id' => $user?->id,
            'payload' => base64_encode(serialize(['_token' => Str::random(40), Auth::guard('web')->getName() => $user?->id])),
            'last_activity' => now()->subHours($hours)->timestamp,
        ]);

        return $id;
    }

    private function handler(): PdaDatabaseSessionHandler
    {
        return new PdaDatabaseSessionHandler(DB::connection(), 'sessions', 120, app());
    }

    public function test_database_driver_uses_role_aware_session_handler(): void
    {
        config(['session.driver' => 'database']);
        app('session')->forgetDrivers();
        $this->assertInstanceOf(PdaDatabaseSessionHandler::class, app('session')->driver()->getHandler());
    }

    public function test_forklift_session_survives_offline_shift_but_other_roles_keep_two_hour_limit(): void
    {
        $forklift = User::factory()->forkliftDriver()->create();
        $handler = $this->handler();
        $this->assertNotSame('', $handler->read($this->sessionRow($forklift, 15)));
        $this->assertSame('', $handler->read($this->sessionRow($forklift, 17)));
        foreach (['admin', 'supervisor', 'gate_security'] as $role) {
            $user = User::factory()->create(['role' => $role]);
            $this->assertNotSame('', $handler->read($this->sessionRow($user, 1)));
            $this->assertSame('', $handler->read($this->sessionRow($user, 3)));
        }
        $this->assertSame('', $handler->read($this->sessionRow(null, 3)));
    }

    public function test_normal_session_cleanup_preserves_pda_sessions_until_their_own_expiry(): void
    {
        $forklift = User::factory()->forkliftDriver()->create();
        $admin = User::factory()->admin()->create();
        $pda = $this->sessionRow($forklift, 8);
        $expiredPda = $this->sessionRow($forklift, 17);
        $expiredAdmin = $this->sessionRow($admin, 3);
        $freshAdmin = $this->sessionRow($admin, 1);
        $guest = $this->sessionRow(null, 3);
        $this->handler()->gc(120 * 60);
        foreach ([$pda, $freshAdmin] as $id) {
            $this->assertDatabaseHas('sessions', ['id' => $id]);
        }
        foreach ([$expiredPda, $expiredAdmin, $guest] as $id) {
            $this->assertDatabaseMissing('sessions', ['id' => $id]);
        }
    }

    public function test_deactivated_or_reassigned_operator_does_not_keep_extended_session(): void
    {
        $user = User::factory()->forkliftDriver()->create();
        $id = $this->sessionRow($user, 8);
        $user->update(['is_active' => false]);
        $this->assertSame('', $this->handler()->read($id));
        $user->update(['is_active' => true, 'role' => 'admin']);
        $this->assertSame('', $this->handler()->read($id));
    }

    public function test_cookie_lifetime_is_extended_for_forklift_only(): void
    {
        foreach (['forklift_driver' => 960, 'admin' => 120, 'supervisor' => 120, 'gate_security' => 120] as $role => $minutes) {
            config(['session.lifetime' => 120]);
            $this->actingAs(User::factory()->create(['role' => $role]));
            $response = $this->getJson('/cold-storage/pda/api?device_id='.Str::uuid());
            $cookie = $response->getCookie(config('session.cookie'));
            $this->assertNotNull($cookie);
            $this->assertEqualsWithDelta(now()->addMinutes($minutes)->timestamp, $cookie->getExpiresTime(), 2);
        }
    }

    public function test_real_database_session_can_reach_private_pda_api_after_eight_hours(): void
    {
        $user = User::factory()->forkliftDriver()->create();
        config(['session.driver' => 'database']);
        app('session')->forgetDrivers();
        Auth::forgetGuards();
        $id = $this->sessionRow($user, 8);
        Auth::forgetGuards();
        $this->withCredentials()->withCookie(config('session.cookie'), $id)
            ->getJson('/cold-storage/pda/api?device_id='.Str::uuid())
            ->assertOk()->assertJsonPath('data.user_id', $user->id)
            ->assertJsonPath('data.offline_window_minutes', 960);
    }

    public function test_expired_database_session_cannot_reach_private_pda_api(): void
    {
        $user = User::factory()->forkliftDriver()->create();
        config(['session.driver' => 'database']);
        app('session')->forgetDrivers();
        Auth::forgetGuards();
        $id = $this->sessionRow($user, 17);
        Auth::forgetGuards();
        $this->withCredentials()->withCookie(config('session.cookie'), $id)
            ->getJson('/cold-storage/pda/api?device_id='.Str::uuid())->assertUnauthorized();
    }

    public function test_reauthentication_returns_to_pda_and_login_issues_extended_cookie(): void
    {
        $user = User::factory()->forkliftDriver()->create(['username' => 'shift-driver', 'password' => 'shift-password']);
        $this->get('/cold-storage/pda/password')->assertRedirect(route('cold-storage.login'))
            ->assertSessionHas('url.intended', route('pda.workspace'));
        Livewire::test(Login::class)->fillForm(['username' => $user->username, 'password' => 'shift-password'])
            ->call('authenticate')->assertHasNoFormErrors()->assertRedirect(UserRole::FORKLIFT_DRIVER->portalUrl());
        $this->assertAuthenticatedAs($user);
        $this->assertSame(960, config('session.lifetime'));
    }
}
