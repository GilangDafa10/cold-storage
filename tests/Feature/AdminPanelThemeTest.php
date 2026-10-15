<?php

namespace Tests\Feature;

use Tests\TestCase;

/**
 * User minta settingan default panel dibuat cerah (termasuk login page)
 * (2026-09-02). `->defaultThemeMode(Light)` sendirian TERBUKTI tidak
 * cukup -- itu cuma "default kalau localStorage kosong", begitu ada apa
 * pun tersimpan di `localStorage.theme` (browser mana pun yang pernah
 * di-toggle dark/system sebelumnya) itu yang menang, termasuk di halaman
 * login (satu base layout yang sama). `->darkMode(false)` yang benar-
 * benar mematikan dark mode -- lihat komentar panjang di
 * AdminPanelProvider.php.
 */
class AdminPanelThemeTest extends TestCase
{
    public function test_dark_mode_is_disabled_panel_wide(): void
    {
        $this->assertFalse(filament()->hasDarkMode());
    }

    public function test_desktop_sidebar_supports_a_compact_native_rail(): void
    {
        $this->assertTrue(filament()->isSidebarCollapsibleOnDesktop());
        $this->assertFalse(filament()->isSidebarFullyCollapsibleOnDesktop());
        $this->assertSame('4.5rem', filament()->getCollapsedSidebarWidth());
        $this->assertSame('15rem', filament()->getSidebarWidth());
    }
}
