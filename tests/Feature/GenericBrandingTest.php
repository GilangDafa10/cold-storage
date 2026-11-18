<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Branding panel. Sejarah: 2026-09-03 rebrand ke "PT. Ocean Mega Persada"
 * + logo asli, dibatalkan 2026-09-04 (identitas generik "Warehouse
 * Management System"), lalu brand mark ikon generik 2026-09-08.
 *
 * REVISI 2026-09-28 (permintaan eksplisit user, mengirim gambar logo): brand
 * sekarang **PT Kent Coldstorage Jakarta** dengan logonya
 * (public/images/logo-pt-kent.png) di sidebar. Test ini mengunci brand BARU
 * dan memastikan sisa branding lama (Ocean Mega Persada) tidak kembali.
 */
class GenericBrandingTest extends TestCase
{
    use RefreshDatabase;

    public function test_panel_brand_name_and_logo_are_pt_kent(): void
    {
        $this->assertSame('PT Kent Coldstorage Jakarta', filament()->getBrandName());

        $logoHtml = (string) filament()->getBrandLogo();

        $this->assertStringContainsString('wms-brand-mark', $logoHtml);
        $this->assertStringContainsString('images/logo-pt-kent.png', $logoHtml);
        $this->assertStringContainsString('alt="PT Kent Coldstorage Jakarta"', $logoHtml);
        $this->assertStringNotContainsString('Ocean', $logoHtml);
        $this->assertNull(filament()->getFavicon());
    }

    public function test_logo_file_exists_and_is_a_reasonably_small_png(): void
    {
        $path = public_path('images/logo-pt-kent.png');

        $this->assertFileExists($path);
        $this->assertSame(IMAGETYPE_PNG, exif_imagetype($path));
        $this->assertLessThan(300 * 1024, filesize($path), 'logo sidebar tidak boleh berat');
        [$w, $h] = getimagesize($path);
        $this->assertSame($w, $h, 'logo persegi');
    }

    public function test_login_page_shows_the_new_brand_name(): void
    {
        $this->get('/cold-storage/admin')->assertRedirect('/cold-storage/login');
        $html = $this->get('/cold-storage/login')->assertOk()->getContent();

        $this->assertStringContainsString('PT Kent Coldstorage Jakarta', $html);
        $this->assertStringNotContainsString('Warehouse Management System', $html);
        $this->assertStringNotContainsString('Ocean Mega Persada', $html);
    }

    public function test_sidebar_header_renders_the_logo_image_on_a_white_card_with_the_new_name(): void
    {
        $this->actingAs(User::factory()->admin()->create());

        $html = $this->get('/cold-storage/admin/home')->assertOk()->getContent();

        $this->assertStringContainsString('logo-pt-kent.png', $html);
        $this->assertStringContainsString('wms-brand-mark__img', $html);
        $this->assertStringContainsString('PT Kent Coldstorage', $html);
        $this->assertStringContainsString('Jakarta', $html);
        $this->assertStringNotContainsString('Warehouse Management System', $html);
        $this->assertStringNotContainsString('Ocean Mega Persada', $html);
        // The theme is built once; the Vite manifest owns its versioned filename.
        $this->assertStringContainsString('build/assets/admin-', $html);
        $this->assertMatchesRegularExpression(
            '/\.wms-brand-mark__logo-wrapper\s*\{[^}]*background-color:\s*var\(--wms-panel\)/i',
            $this->compiledPanelCss(),
        );
    }

    public function test_old_company_logo_file_stays_deleted(): void
    {
        $this->assertFileDoesNotExist(public_path('images/logo-ocean-mega-persada.png'));
    }
}
