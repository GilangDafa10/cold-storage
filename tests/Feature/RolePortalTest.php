<?php

namespace Tests\Feature;

use App\Filament\Pages\Dashboard;
use App\Filament\Pages\ScanGateOut;
use App\Models\User;
use App\UserRole;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class RolePortalTest extends TestCase
{
    use RefreshDatabase;

    public static function portals(): array
    {
        return [
            ['supervisor', UserRole::SUPERVISOR, 'password'],
            ['admin', UserRole::ADMIN, 'password'],
            ['forklift', UserRole::FORKLIFT_DRIVER, 'pin'],
            ['gate', UserRole::GATE_SECURITY, 'pin'],
        ];
    }

    private function account(UserRole $role): User
    {
        return User::factory()->create([
            'username' => $role->portalSlug(), 'role' => $role,
            'password' => 'demo1234', 'pda_pin' => $role->usesPin() ? '123456' : null,
        ]);
    }

    #[DataProvider('portals')]
    public function test_portals_render_their_own_login_form(string $portal, UserRole $role, string $field): void
    {
        $this->get('/cold-storage/'.$portal)->assertOk()
            ->assertSee('Masuk '.$role->label())
            ->assertSee('name="'.$field.'"', false)
            ->assertDontSee('name="'.($field === 'pin' ? 'password' : 'pin').'"', false)
            ->assertHeader('Cache-Control', 'no-store, private');
    }

    #[DataProvider('portals')]
    public function test_uppercase_and_mixed_case_usernames_login_to_the_correct_workspace(string $portal, UserRole $role, string $field): void
    {
        $user = $this->account($role);
        foreach ([strtoupper($portal), ucfirst($portal), ' '.$portal.' '] as $username) {
            auth()->logout();
            $this->post('/cold-storage/'.$portal.'/login', [
                'username' => $username, $field => $field === 'pin' ? '123456' : 'demo1234',
            ])->assertRedirect($role->portalUrl())->assertSessionMissing('url.intended');
            $this->assertAuthenticatedAs($user);
            if ($role === UserRole::FORKLIFT_DRIVER) {
                $this->get($role->portalUrl())->assertOk()->assertHeader('X-PDA-Shell', 'forklift')
                    ->assertSee('data-forklift="true"', false)->assertDontSee('name="pin"', false);
            } else {
                $this->get($role->portalUrl())->assertRedirect($role === UserRole::GATE_SECURITY
                    ? ScanGateOut::getUrl(panel: 'admin') : Dashboard::getUrl(panel: 'admin'));
            }
        }
    }

    #[DataProvider('portals')]
    public function test_wrong_credentials_and_disabled_users_are_rejected_without_flashing_secrets(string $portal, UserRole $role, string $field): void
    {
        $user = $this->account($role);
        $this->from($role->portalUrl())->post('/cold-storage/'.$portal.'/login', [
            'username' => $portal, $field => $field === 'pin' ? '999999' : 'wrong-password',
        ])->assertRedirect($role->portalUrl())->assertSessionHasErrors($field)
            ->assertSessionMissing('_old_input.'.$field);
        $this->assertGuest();
        $user->update(['is_active' => false]);
        $this->post('/cold-storage/'.$portal.'/login', [
            'username' => $portal, $field => $field === 'pin' ? '123456' : 'demo1234',
        ])->assertSessionHasErrors($field);
        $this->assertGuest();
    }

    public function test_portal_rejects_accounts_of_another_role_even_with_correct_credentials(): void
    {
        $this->account(UserRole::SUPERVISOR);
        $this->post('/cold-storage/admin/login', ['username' => 'supervisor', 'password' => 'demo1234'])
            ->assertSessionHasErrors('password');
        $this->assertGuest();
        $this->account(UserRole::GATE_SECURITY);
        $this->post('/cold-storage/forklift/login', ['username' => 'gate', 'pin' => '123456'])
            ->assertSessionHasErrors('pin');
        $this->assertGuest();
    }

    public function test_switching_from_gate_to_forklift_is_explicit_and_rotates_the_session(): void
    {
        $gate = $this->account(UserRole::GATE_SECURITY);
        $forklift = $this->account(UserRole::FORKLIFT_DRIVER);
        $this->actingAs($gate)->withSession(['old_role_marker' => 'gate']);
        $this->get('/cold-storage/forklift')->assertOk()->assertSee('Akun aktif:')
            ->assertSee('Ganti ke akun Forklift Driver')->assertDontSee('name="pin"', false);
        $this->post('/cold-storage/forklift/login', ['username' => 'forklift', 'pin' => '123456'])
            ->assertSessionHasErrors('username');
        $this->assertAuthenticatedAs($gate);
        $oldId = session()->getId();
        $oldToken = session()->token();
        $this->post('/cold-storage/forklift/switch')->assertRedirect('/cold-storage/forklift')
            ->assertSessionMissing('old_role_marker');
        $this->assertGuest();
        $this->assertNotSame($oldId, session()->getId());
        $this->assertNotSame($oldToken, session()->token());
        $this->post('/cold-storage/forklift/login', ['username' => 'forklift', 'pin' => '123456'])
            ->assertRedirect('/cold-storage/forklift');
        $this->assertAuthenticatedAs($forklift);
    }

    public function test_forklift_switch_uses_the_existing_handover_guards(): void
    {
        $forklift = $this->account(UserRole::FORKLIFT_DRIVER);
        $this->actingAs($forklift)->get('/cold-storage/gate')->assertOk()
            ->assertSee('Ganti Operator')->assertDontSee('/gate/switch', false);
        $this->post('/cold-storage/gate/switch')->assertSessionHasErrors('username');
        $this->assertAuthenticatedAs($forklift);
    }

    public function test_each_portal_rate_limits_failed_credentials(): void
    {
        foreach (self::portals() as [$portal, $role, $field]) {
            $this->account($role);
            for ($i = 0; $i < 5; $i++) {
                $this->post('/cold-storage/'.$portal.'/login', ['username' => strtoupper($portal), $field => '999999'])
                    ->assertSessionHasErrors($field);
            }
            $this->post('/cold-storage/'.$portal.'/login', ['username' => $portal, $field => $role->usesPin() ? '123456' : 'demo1234'])
                ->assertSessionHasErrors([$field => 'Terlalu banyak percobaan. Tunggu satu menit lalu coba kembali.']);
            $this->assertGuest();
        }
    }

    public function test_old_pda_links_lead_to_the_forklift_portal_and_gate_does_not_get_an_offline_shell(): void
    {
        $this->get('/cold-storage/pda/login')->assertRedirect('/cold-storage/forklift');
        $this->get('/cold-storage/pda/workspace')->assertRedirect('/cold-storage/forklift');
        $this->actingAs($this->account(UserRole::GATE_SECURITY))->get('/cold-storage/pda/workspace')
            ->assertRedirect(\App\Filament\Pages\ScanGateOut::getUrl(panel: 'admin'));
    }

    public function test_role_logout_returns_to_its_own_portal(): void
    {
        foreach ([UserRole::SUPERVISOR, UserRole::ADMIN, UserRole::GATE_SECURITY] as $role) {
            $this->actingAs($this->account($role))->post(route('filament.admin.auth.logout'))
                ->assertRedirect($role->portalUrl());
            $this->assertGuest();
        }
    }

    public function test_worker_covers_the_canonical_forklift_url_and_never_precaches_login_html(): void
    {
        $this->get('/cold-storage/pda/sw.js')->assertOk()->assertHeader('Service-Worker-Allowed', '/cold-storage/')
            ->assertSee('/cold-storage/forklift', false)->assertSee('X-PDA-Shell', false);
    }
}
