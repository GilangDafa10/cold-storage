<?php

namespace Tests\Feature;

use Tests\TestCase;

/**
 * Review 3 S11 (2026-09-08): halaman 404 dulu polos & berbahasa Inggris
 * ("404 Not Found" apa adanya), tanpa header aplikasi dan tanpa tautan
 * kembali ke Home. Custom resources/views/errors/404.blade.php sekarang
 * menggantikan default Laravel.
 */
class CustomNotFoundPageTest extends TestCase
{
    public function test_unknown_route_shows_custom_indonesian_404_page_with_home_link(): void
    {
        config(['app.debug' => false]);

        $response = $this->get('/cold-storage/admin/rute-yang-tidak-pernah-ada-'.uniqid());

        $response->assertNotFound();
        $response->assertSee('Halaman Tidak Ditemukan');
        $response->assertSee('Kembali ke Home');
        $response->assertDontSee('Whoops', false);
    }
}
