<?php

namespace Tests\Feature;

use Filament\Facades\Filament;
use Tests\TestCase;

/**
 * Regresi test-dev-a.md #12, lapis 3: Export Excel akhirnya benar-benar
 * selesai & tersimpan ke tabel `notifications` (lapis 1 & 2 sudah
 * diperbaiki), tapi tanpa `->databaseNotifications()` di panel provider,
 * user tidak akan pernah MELIHATNYA sama sekali -- tidak ada bell icon,
 * tidak ada polling. Notifikasinya tersimpan diam-diam di DB, tidak
 * berguna buat siapa pun.
 */
class AdminPanelNotificationsTest extends TestCase
{
    public function test_admin_panel_has_database_notifications_enabled(): void
    {
        $panel = Filament::getPanel('admin');

        $this->assertTrue(
            $panel->hasDatabaseNotifications(),
            '->databaseNotifications() belum diaktifkan di AdminPanelProvider -- notifikasi export/import yang lewat sendToDatabase() (queue connection != sync) tidak akan pernah muncul di UI.'
        );
    }
}
