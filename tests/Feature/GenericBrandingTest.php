<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Revisi (2026-09-04, user: "gausah pake logo dan hapus nama PT nya, aku
 * disuruh revisi, harusnya ini Warehouse Management System aja...
 * jadi bebas"): rebrand ke "PT. Ocean Mega Persada" + logo asli
 * (2026-09-03) dibatalkan -- app ini balik jadi identitas GENERIK, tidak
 * terikat ke perusahaan klien tertentu. Lihat komentar lengkap di
 * AdminPanelProvider::panel() (->brandName()).
 *
 * Test ini mengunci dua hal supaya keduanya tidak diam-diam balik kalau
 * suatu saat ada yang coba "beresin" branding lagi tanpa tahu konteks
 * revisi ini: (1) TIDAK ADA lagi referensi ke nama PT/logo file lama di
 * mana pun; (2) brand name generik benar-benar tampil, bukan cuma hilang
 * tanpa pengganti.
 */
class GenericBrandingTest extends TestCase
{
    use RefreshDatabase;

    public function test_panel_brand_is_generic_with_no_logo(): void
    {
        $this->assertSame('Warehouse Management System', filament()->getBrandName());
        $this->assertNull(filament()->getBrandLogo(), 'Tidak boleh ada logo lagi -- fallback ke teks brand name polos.');
        $this->assertNull(filament()->getFavicon(), 'Favicon lama (logo perusahaan) sudah dihapus, tidak digantikan favicon lain.');
    }

    public function test_login_page_shows_generic_brand_name_and_no_logo_image(): void
    {
        $html = $this->get('/cold-storage/admin/login')->assertOk()->getContent();

        $this->assertStringContainsString('Warehouse Management System', $html);
        $this->assertStringNotContainsString('Ocean Mega Persada', $html);
        $this->assertStringNotContainsString('logo-ocean-mega-persada', $html);
        $this->assertStringNotContainsString('<img', $html, 'Halaman login tidak boleh render <img> logo apa pun lagi.');
    }

    public function test_sidebar_header_shows_generic_brand_name_and_no_logo_image(): void
    {
        $this->actingAs(User::factory()->admin()->create());

        $html = $this->get('/cold-storage/admin')->assertOk()->getContent();

        $this->assertStringContainsString('Warehouse Management System', $html);
        $this->assertStringNotContainsString('Ocean Mega Persada', $html);
        $this->assertStringNotContainsString('logo-ocean-mega-persada', $html);
    }

    public function test_logo_asset_file_no_longer_exists(): void
    {
        $this->assertFileDoesNotExist(public_path('images/logo-ocean-mega-persada.png'));
    }
}
