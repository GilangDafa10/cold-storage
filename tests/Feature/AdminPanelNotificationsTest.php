<?php

namespace Tests\Feature;

use App\Models\User;
use Filament\Facades\Filament;
use Filament\Livewire\DatabaseNotifications;
use Filament\Notifications\DatabaseNotification;
use Filament\Notifications\Notification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Livewire\Livewire;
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
    use RefreshDatabase;

    public function test_admin_panel_has_database_notifications_enabled(): void
    {
        $panel = Filament::getPanel('admin');

        $this->assertTrue(
            $panel->hasDatabaseNotifications(),
            '->databaseNotifications() belum diaktifkan di AdminPanelProvider -- notifikasi export/import yang lewat sendToDatabase() (queue connection != sync) tidak akan pernah muncul di UI.'
        );
    }

    public function test_notifications_render_in_a_bell_anchored_popover_including_the_empty_state(): void
    {
        $this->actingAs(User::factory()->admin()->create());

        Livewire::test(DatabaseNotifications::class)
            ->assertSeeHtml('wms-notifications-panel')
            ->assertSeeHtml('x-float.placement.bottom-end')
            ->assertSeeHtml('aria-controls="kent-database-notifications"')
            ->assertSeeHtml('wms-notifications-empty')
            ->assertDontSeeHtml('fi-modal-slide-over-window');
    }

    public function test_popover_retains_notification_actions_and_only_changes_the_current_users_records(): void
    {
        $user = User::factory()->admin()->create();
        $other = User::factory()->admin()->create();
        foreach ([$user, $other] as $recipient) {
            $recipient->notifications()->create([
                'id' => (string) Str::uuid(),
                'type' => DatabaseNotification::class,
                'data' => Notification::make()->title('Notifikasi '.$recipient->id)->body('File ekspor siap diunduh.')->getDatabaseMessage(),
            ]);
        }
        $this->actingAs($user);

        $component = Livewire::test(DatabaseNotifications::class)
            ->assertSee('Notifikasi '.$user->id)
            ->assertDontSee('Notifikasi '.$other->id)
            ->assertSeeHtml('wire:click="markAllNotificationsAsRead"')
            ->assertSeeHtml('wire:click="clearNotifications"')
            ->call('markAllNotificationsAsRead');
        $this->assertSame(0, $user->unreadNotifications()->count());
        $this->assertSame(1, $other->unreadNotifications()->count());
        $component->call('clearNotifications')->assertSeeHtml('wms-notifications-empty');
        $this->assertSame(0, $user->notifications()->count());
        $this->assertSame(1, $other->notifications()->count());
    }
}
