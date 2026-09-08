<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Review 3 K3 (2026-09-08): sidebar drawer tampil TERBUKA menutupi seluruh
 * layar di HP pada kunjungan pertama (localStorage kosong total). Root
 * cause dikonfirmasi di compiled JS Filament (public/js/filament/filament/app.js,
 * BUKAN kode custom project) -- Alpine store `sidebar.isOpen` default
 * `true`, dipersist ke satu kunci localStorage `isOpen` yang DIPAKAI
 * BERSAMA desktop & mobile, tidak ada logika viewport sama sekali. Justru
 * Forklift Driver & Gate/Security (paling sering pakai HP) paling parah
 * kena. Lihat komentar lengkap fix-nya di AdminPanelProvider.php
 * (renderHook PanelsRenderHook::HEAD_START).
 */
class MobileSidebarDefaultClosedTest extends TestCase
{
    use RefreshDatabase;

    protected function scriptTag(string $html): string
    {
        preg_match('/<script>\s*\(function \(\) \{.*?isOpen.*?\}\)\(\);\s*<\/script>/s', $html, $matches);

        return $matches[0] ?? '';
    }

    public function test_login_page_head_pre_seeds_localstorage_to_close_drawer_on_first_mobile_visit(): void
    {
        $html = $this->get('/cold-storage/admin/login')->assertOk()->getContent();

        $script = $this->scriptTag($html);
        $this->assertNotSame('', $script, 'Script pre-seed localStorage isOpen harus ada di <head> halaman login juga -- satu layout dasar yang sama dengan halaman admin lainnya.');

        $this->assertStringContainsString("window.innerWidth < 1024", $script, 'Breakpoint harus sama persis dengan breakpoint `lg` yang dipakai Filament sendiri untuk overlay drawer (lihat class lg:hidden di layout).');
        $this->assertStringContainsString("localStorage.getItem('isOpen') === null", $script, 'Cuma boleh nimpa kalau BELUM PERNAH ada preferensi tersimpan -- jangan timpa paksa pilihan user yang sudah ada.');
        $this->assertStringContainsString("localStorage.setItem('isOpen', 'false')", $script, 'Harus set ke tertutup (false), bukan sekadar dibaca.');
    }

    public function test_pre_seed_script_appears_before_filament_own_alpine_script_in_head(): void
    {
        $this->actingAs(User::factory()->admin()->create());

        $html = $this->get('/cold-storage/admin')->assertOk()->getContent();

        $scriptPos = strpos($html, "localStorage.setItem('isOpen'");
        $headEndPos = strpos($html, '</head>');

        $this->assertNotFalse($scriptPos, 'Script pre-seed harus ada di halaman admin (bukan cuma login).');
        $this->assertNotFalse($headEndPos);
        $this->assertLessThan(
            $headEndPos,
            $scriptPos,
            'Script pre-seed harus berada di dalam <head> (HEAD_START) supaya jalan SEBELUM Alpine/JS Filament sempat baca localStorage -- kalau taruh setelah </head>, drawer sempat "flash" kebuka dulu baru ketutup.'
        );
    }
}
