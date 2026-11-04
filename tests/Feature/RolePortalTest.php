<?php

namespace Tests\Feature;

use App\Filament\Pages\Auth\Login;
use App\Http\Controllers\RolePortalController;
use App\Models\User;
use App\UserRole;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class RolePortalTest extends TestCase
{
    use RefreshDatabase;

    public static function portals(): array
    {
        return array_map(fn (UserRole $role): array => [$role], UserRole::cases());
    }

    private function account(UserRole $role): User
    {
        return User::factory()->create([
            'username' => $role->portalSlug(), 'role' => $role,
            'password' => 'demo1234', 'pda_pin' => '012345',
        ]);
    }

    #[DataProvider('portals')]
    public function test_guest_role_urls_redirect_to_the_shared_login(UserRole $role): void
    {
        $this->get($role->portalUrl())->assertRedirect(route('cold-storage.login'));
    }

    public function test_shared_login_has_one_username_and_one_password_or_pin_field(): void
    {
        $this->get('/cold-storage/login')->assertOk()->assertSee('Username')->assertSee('Password / PIN')
            ->assertDontSee('Masuk Forklift Driver')->assertDontSee('Masuk Gate / Security');
    }

    #[DataProvider('portals')]
    public function test_password_login_detects_role_and_normalizes_username(UserRole $role): void
    {
        $user = $this->account($role);
        Livewire::test(Login::class)->fillForm(['username' => ' '.strtoupper($user->username).' ', 'password' => 'demo1234'])
            ->call('authenticate')->assertHasNoFormErrors()->assertRedirect(RolePortalController::destination($role));
        $this->assertAuthenticatedAs($user);
        if ($role === UserRole::FORKLIFT_DRIVER) {
            $this->get($role->portalUrl())->assertOk()->assertHeader('X-PDA-Shell', 'forklift');
        }
    }

    #[DataProvider('portals')]
    public function test_pin_login_preserves_password_and_pin_hashes_and_rotates_session(UserRole $role): void
    {
        $user = $this->account($role);
        $hashes = $user->only(['password', 'pda_pin']);
        $this->withSession(['url.intended' => 'https://other.example/path']);
        $oldId = session()->getId();
        Livewire::test(Login::class)->fillForm(['username' => ucfirst($user->username), 'password' => '012345'])
            ->call('authenticate')->assertHasNoFormErrors()->assertRedirect(RolePortalController::destination($role));
        $this->assertAuthenticatedAs($user);
        $this->assertNotSame($oldId, session()->getId());
        $this->assertSame($hashes, $user->fresh()->only(['password', 'pda_pin']));
    }

    #[DataProvider('portals')]
    public function test_incorrect_secrets_and_inactive_accounts_cannot_login(UserRole $role): void
    {
        $user = $this->account($role);
        Livewire::test(Login::class)->fillForm(['username' => $user->username, 'password' => '999999'])
            ->call('authenticate')->assertHasErrors(['data.username']);
        $this->assertGuest();
        $user->update(['is_active' => false]);
        foreach (['012345', 'demo1234'] as $secret) {
            Livewire::test(Login::class)->fillForm(['username' => $user->username, 'password' => $secret])
                ->call('authenticate')->assertHasErrors(['data.username']);
            $this->assertGuest();
        }
    }

    public function test_pin_is_account_specific_and_missing_pin_does_not_accept_a_default(): void
    {
        $this->account(UserRole::FORKLIFT_DRIVER);
        $gate = $this->account(UserRole::GATE_SECURITY);
        $gate->update(['pda_pin' => null]);
        Livewire::test(Login::class)->fillForm(['username' => $gate->username, 'password' => '012345'])
            ->call('authenticate')->assertHasErrors(['data.username']);
        $this->assertGuest();
    }

    public function test_old_login_posts_only_redirect_and_never_authenticate_or_flash_secrets(): void
    {
        foreach (UserRole::cases() as $role) {
            $user = $this->account($role);
            $this->post($role->portalUrl().'/login', ['username' => $user->username, 'password' => 'demo1234', 'pin' => '012345'])
                ->assertRedirect(route('cold-storage.login'))->assertSessionMissing('_old_input.password')->assertSessionMissing('_old_input.pin');
            $this->assertGuest();
        }
        $this->post('/cold-storage/pda/login', ['username' => 'forklift', 'pin' => '012345'])
            ->assertRedirect(route('cold-storage.login'));
        $this->assertGuest();
    }

    public function test_authenticated_role_aliases_return_to_current_workspace_without_switching_accounts(): void
    {
        $gate = $this->account(UserRole::GATE_SECURITY);
        $this->actingAs($gate)->get('/cold-storage/forklift')->assertRedirect(RolePortalController::destination($gate->role));
        $this->assertAuthenticatedAs($gate);
    }

    public function test_switching_accounts_ends_session_and_returns_to_shared_login(): void
    {
        $this->actingAs($this->account(UserRole::GATE_SECURITY))->withSession(['old_role_marker' => 'gate']);
        $oldId = session()->getId();
        $oldToken = session()->token();
        $this->post('/cold-storage/forklift/switch')->assertRedirect(route('cold-storage.login'))->assertSessionMissing('old_role_marker');
        $this->assertGuest();
        $this->assertNotSame($oldId, session()->getId());
        $this->assertNotSame($oldToken, session()->token());
    }

    public function test_forklift_switch_keeps_the_existing_handover_guards(): void
    {
        $forklift = $this->account(UserRole::FORKLIFT_DRIVER);
        $this->actingAs($forklift)->post('/cold-storage/gate/switch')->assertSessionHasErrors('username');
        $this->assertAuthenticatedAs($forklift);
    }

    public function test_old_pda_entry_urls_redirect_to_shared_login(): void
    {
        foreach (['/cold-storage/pda/login', '/cold-storage/pda/password', '/cold-storage/pda/workspace', '/cold-storage/pda/menus/putaway', '/cold-storage/pda/menus/move'] as $url) {
            $this->get($url)->assertRedirect(route('cold-storage.login'));
        }
    }

    #[DataProvider('portals')]
    public function test_all_roles_logout_to_shared_login(UserRole $role): void
    {
        $this->actingAs($this->account($role))->post(route('filament.admin.auth.logout'))
            ->assertRedirect(route('cold-storage.login'));
        $this->assertGuest();
    }

    public function test_worker_caches_only_the_forklift_shell_and_never_login_html(): void
    {
        $this->get('/cold-storage/pda/sw.js')->assertOk()->assertHeader('Service-Worker-Allowed', '/cold-storage/')
            ->assertSee('/cold-storage/forklift', false)->assertSee('X-PDA-Shell', false);
    }
}
