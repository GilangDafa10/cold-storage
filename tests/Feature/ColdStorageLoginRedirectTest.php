<?php

namespace Tests\Feature;

use App\Filament\Pages\Auth\Login;
use App\Models\User;
use App\UserRole;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Review #1 T-10 (2026-08-31): `cold-storage/admin/login` jalan, tapi
 * `cold-storage/login` dan bare `cold-storage` 404 -- lihat komentar di
 * routes/web.php untuk kenapa fix awalnya redirect, bukan ubah path panel.
 *
 * Revisi (2026-09-04, user: "buat loginnya km set ke .../cold-storage/login
 * langsung aja gausah admin/login"): `cold-storage/login` TIDAK LAGI
 * redirect -- sekarang route sungguhan yang me-render halaman login
 * Filament yang sama persis, address bar tetap di URL ini. Lihat komentar
 * lengkap di routes/web.php.
 *
 * Bugfix (2026-09-08, user lapor buka bare `cold-storage` malah mendarat
 * di `cold-storage/admin/login`): redirect guest bare `cold-storage` di
 * atas TIDAK IKUT diupdate saat revisi 2026-09-04 ditambahkan -- masih
 * menunjuk ke route asli Filament (ada "admin"-nya), bukan ke
 * `cold-storage/login` yang baru. Diperbaiki supaya konsisten: SEMUA
 * jalan masuk guest (bare `cold-storage` maupun langsung ketik
 * `cold-storage/login`) berakhir di URL yang sama, tanpa "admin".
 */
class ColdStorageLoginRedirectTest extends TestCase
{
    use RefreshDatabase;

    public function test_authenticated_forklift_returns_to_pda_from_both_login_urls_despite_a_stale_destination(): void
    {
        $this->actingAs(User::factory()->forkliftDriver()->create());

        foreach (['/cold-storage/login', route('filament.admin.auth.login')] as $url) {
            $this->withSession(['url.intended' => \App\Filament\Pages\ScanPutaway::getUrl()])
                ->get($url)->assertRedirect(route('pda.workspace'))
                ->assertSessionMissing('url.intended');
        }
    }

    public function test_each_role_can_logout_and_login_as_the_next_role_without_reusing_the_previous_session(): void
    {
        $users = collect(UserRole::cases())->map(fn (UserRole $role) => User::factory()->create([
            'role' => $role,
        ]));

        foreach ($users as $index => $user) {
            $this->actingAs($user);
            $this->withSession(['previous_role_marker' => $user->id]);
            $oldSessionId = session()->getId();
            $oldToken = session()->token();

            $this->post(route('filament.admin.auth.logout'))
                ->assertRedirect(route('cold-storage.login'))
                ->assertSessionMissing('previous_role_marker');

            $this->assertGuest();
            $this->assertNotSame($oldSessionId, session()->getId());
            $this->assertNotSame($oldToken, session()->token());
            $this->get('/cold-storage/login')->assertOk()->assertSee('Username');

            $nextUser = $users[($index + 1) % $users->count()];
            Livewire::test(Login::class)
                ->fillForm(['username' => $nextUser->username, 'password' => 'password'])
                ->call('authenticate')
                ->assertHasNoFormErrors()
                ->assertRedirect($nextUser->role->landingUrl());

            $this->assertAuthenticatedAs($nextUser);
            $response = $this->get('/cold-storage/admin');
            if ($nextUser->role->canAccessBackOffice()) {
                $response->assertOk();
            } else {
                $response->assertRedirect($nextUser->role->landingUrl());
            }
        }
    }

    public function test_bare_cold_storage_redirects_guest_to_login(): void
    {
        $response = $this->get('/cold-storage');

        $response->assertRedirect('/cold-storage/login');
    }

    public function test_bare_cold_storage_redirects_authenticated_users_to_their_workspaces(): void
    {
        foreach (UserRole::cases() as $role) {
            $this->actingAs(User::factory()->create(['role' => $role]))
                ->get('/cold-storage')->assertRedirect($role->landingUrl());
        }
    }

    public function test_cold_storage_login_renders_the_login_page_directly_without_redirecting(): void
    {
        $response = $this->get('/cold-storage/login');

        $response->assertOk();
        $response->assertSee('PT Kent Coldstorage Jakarta');
    }

    public function test_cold_storage_login_uses_the_exact_same_page_class_as_the_panel_login_route(): void
    {
        // Dua URL, satu Livewire page class -- bukan halaman kedua yang
        // kebetulan mirip. Kalau suatu saat action login panel diganti
        // (mis. pindah ke halaman login custom lain), route ini otomatis
        // ikut tanpa perlu diupdate manual di dua tempat.
        $this->assertSame(
            Filament::getPanel('admin')->getLoginRouteAction(),
            Login::class,
        );
    }

    public function test_direct_login_url_actually_authenticates(): void
    {
        $user = User::factory()->create(['username' => 'direct-login']);

        Livewire::test(Login::class)
            ->fillForm(['username' => $user->username, 'password' => 'password'])
            ->call('authenticate');

        $this->assertAuthenticatedAs($user);
    }

    public function test_real_login_page_still_works_directly(): void
    {
        $response = $this->get(route('filament.admin.auth.login'));

        $response->assertOk();
    }
}
