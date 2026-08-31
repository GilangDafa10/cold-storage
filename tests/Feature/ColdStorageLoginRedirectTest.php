<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Review #1 T-10 (2026-08-31): `cold-storage/admin/login` jalan, tapi
 * `cold-storage/login` dan bare `cold-storage` 404 -- lihat komentar di
 * routes/web.php untuk kenapa fix-nya redirect, bukan ubah path panel.
 */
class ColdStorageLoginRedirectTest extends TestCase
{
    use RefreshDatabase;

    public function test_bare_cold_storage_redirects_guest_to_login(): void
    {
        $response = $this->get('/cold-storage');

        $response->assertRedirect(route('filament.admin.auth.login'));
    }

    public function test_bare_cold_storage_redirects_authenticated_user_to_panel_dashboard(): void
    {
        $this->actingAs(User::factory()->create());

        $response = $this->get('/cold-storage');

        $response->assertRedirect(\Filament\Facades\Filament::getPanel('admin')->getUrl());
    }

    public function test_cold_storage_login_redirects_to_real_login_page(): void
    {
        $response = $this->get('/cold-storage/login');

        $response->assertRedirect(route('filament.admin.auth.login'));
    }

    public function test_real_login_page_still_works_directly(): void
    {
        $response = $this->get(route('filament.admin.auth.login'));

        $response->assertOk();
    }
}
