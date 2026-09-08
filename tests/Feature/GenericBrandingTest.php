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
 * Update (2026-09-08, permintaan user, kasih referensi visual): kotak
 * ikon generik (heroicon-o-archive-box) + teks "Warehouse Management
 * System" 2 baris ditambahkan lewat ->brandLogo() sebagai Htmlable
 * (resources/views/filament/brand-mark.blade.php) -- user eksplisit
 * menegaskan ULANG saat minta ini ("jangan pake logo yang tu, itu ga
 * ada hubungannya") supaya TIDAK disalahartikan sebagai logo Ocean Mega
 * Persada balik lagi. `->getBrandLogo()` TIDAK null lagi sejak ini --
 * assertion lama di bawah diupdate supaya tetap menjaring kalau ada yang
 * salah pasang logo PERUSAHAAN (bukan generik) lagi, bukan cuma "logo
 * apa pun".
 *
 * Test ini mengunci supaya tidak diam-diam balik kalau suatu saat ada
 * yang coba "beresin" branding lagi tanpa tahu konteks revisi ini:
 * (1) TIDAK ADA lagi referensi ke nama PT/logo file lama di mana pun;
 * (2) brand name generik benar-benar tampil (kalimat penuh di teks
 * biasa, dua kata terpisah di brand mark 2-baris sidebar); (3) brand
 * mark yang ADA sekarang genuinely generik (ikon heroicon polos, bukan
 * file gambar/logo perusahaan).
 */
class GenericBrandingTest extends TestCase
{
    use RefreshDatabase;

    public function test_panel_brand_is_generic_with_no_company_logo(): void
    {
        $this->assertSame('Warehouse Management System', filament()->getBrandName());

        $logo = filament()->getBrandLogo();
        $this->assertNotNull($logo, 'Brand mark ikon generik (2026-09-08) harus ada -- bukan lagi fallback teks polos.');

        $logoHtml = (string) $logo;
        $this->assertStringContainsString('wms-brand-mark', $logoHtml, 'Brand mark harus pakai markup Htmlable custom (icon + teks), bukan string URL logo.');
        $this->assertStringNotContainsString('<img', $logoHtml, 'Brand mark harus ikon SVG inline (heroicon), bukan file gambar logo perusahaan.');
        $this->assertStringNotContainsString('Ocean', $logoHtml, 'Brand mark tidak boleh menyebut nama perusahaan mana pun.');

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

        // Brand mark 2026-09-08 pecah "Warehouse Management System" jadi
        // 2 baris terpisah (elemen <span> beda, bukan satu string utuh
        // lagi) -- cek dua-duanya ada, bukan gabungan persis seperti
        // dulu.
        $this->assertStringContainsString('Warehouse', $html);
        $this->assertStringContainsString('Management System', $html);
        $this->assertStringContainsString('wms-brand-mark', $html, 'Brand mark ikon (2026-09-08) harus ada di sidebar header.');
        $this->assertStringNotContainsString('Ocean Mega Persada', $html);
        $this->assertStringNotContainsString('logo-ocean-mega-persada', $html);
    }

    public function test_logo_asset_file_no_longer_exists(): void
    {
        $this->assertFileDoesNotExist(public_path('images/logo-ocean-mega-persada.png'));
    }
}
