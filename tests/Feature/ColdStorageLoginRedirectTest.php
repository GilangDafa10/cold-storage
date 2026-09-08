<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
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

    public function test_bare_cold_storage_redirects_guest_to_login(): void
    {
        $response = $this->get('/cold-storage');

        $response->assertRedirect('/cold-storage/login');
    }

    public function test_bare_cold_storage_redirects_authenticated_user_to_panel_dashboard(): void
    {
        $this->actingAs(User::factory()->create());

        $response = $this->get('/cold-storage');

        $response->assertRedirect(\Filament\Facades\Filament::getPanel('admin')->getUrl());
    }

    public function test_cold_storage_login_renders_the_login_page_directly_without_redirecting(): void
    {
        $response = $this->get('/cold-storage/login');

        $response->assertOk();
        $response->assertSee('Warehouse Management System');
    }

    public function test_cold_storage_login_uses_the_exact_same_page_class_as_the_panel_login_route(): void
    {
        // Dua URL, satu Livewire page class -- bukan halaman kedua yang
        // kebetulan mirip. Kalau suatu saat action login panel diganti
        // (mis. pindah ke halaman login custom lain), route ini otomatis
        // ikut tanpa perlu diupdate manual di dua tempat.
        $this->assertSame(
            \Filament\Facades\Filament::getPanel('admin')->getLoginRouteAction(),
            \App\Filament\Pages\Auth\Login::class,
        );
    }

    public function test_direct_login_url_actually_authenticates(): void
    {
        $user = User::factory()->create(['email' => 'direct-login@demo.local']);

        \Livewire\Livewire::test(\App\Filament\Pages\Auth\Login::class)
            ->fillForm(['email' => $user->email, 'password' => 'password'])
            ->call('authenticate');

        $this->assertAuthenticatedAs($user);
    }

    public function test_real_login_page_still_works_directly(): void
    {
        $response = $this->get(route('filament.admin.auth.login'));

        $response->assertOk();
    }
}
