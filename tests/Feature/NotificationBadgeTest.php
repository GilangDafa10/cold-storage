<?php

namespace Tests\Feature;

use App\Models\User;
use Filament\Notifications\DatabaseNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * User minta bell notifikasi punya "bunderan merah kalau ada notif yang
 * belum di clear" (2026-09-03, diulang 2026-09-04 karena masih belum
 * kelihatan).
 *
 * Dua hal berbeda yang keduanya pernah salah dan dikunci di sini:
 *
 * 1. WARNA. Badge bawaan `<x-filament::icon-button>` default-nya
 *    'primary' -- sejak rebrand 'primary' itu BIRU (#0A5CA8), warna yang
 *    sama dengan tombol & nav aktif, bukan warna "perlu perhatian".
 * 2. SYARAT MUNCUL. Filament pakai jumlah BELUM DIBACA
 *    (`$unreadNotificationsCount`), yang jadi 0 begitu panel notifikasi
 *    sekali dibuka -- padahal notifikasinya masih ada di daftar. Yang
 *    diminta user acuannya BELUM DI-CLEAR (baris masih ada), jadi badge
 *    baru hilang setelah tombol "Bersihkan" ditekan.
 *
 * Lihat resources/views/vendor/filament-panels/components/topbar/
 * database-notifications-trigger.blade.php untuk override-nya.
 */
class NotificationBadgeTest extends TestCase
{
    use RefreshDatabase;

    protected function makeNotification(User $user, ?string $readAt): void
    {
        DB::table('notifications')->insert([
            'id' => (string) Str::uuid(),
            'type' => DatabaseNotification::class,
            'notifiable_type' => $user::class,
            'notifiable_id' => $user->id,
            // `format: filament` wajib -- itu filter yang dipakai
            // DatabaseNotifications::getNotificationsQuery(), dan badge
            // harus menghitung persis himpunan yang sama dengan isi panel.
            'data' => json_encode(['format' => 'filament', 'body' => 'Uji']),
            'read_at' => $readAt,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    protected function renderTrigger(): string
    {
        return view('filament-panels::components.topbar.database-notifications-trigger', [
            // Filament mengirim prop ini ke view trigger; override kita
            // sengaja TIDAK memakainya lagi, tapi tetap diteruskan supaya
            // yang dirender di test sama persis dengan yang di produksi.
            'unreadNotificationsCount' => 0,
        ])->render();
    }

    public function test_badge_stays_visible_after_a_notification_is_read_but_not_cleared(): void
    {
        $user = User::factory()->admin()->create();
        $this->actingAs($user);

        // Persis kondisi yang dilaporkan user: notifikasi sudah terbaca
        // (panel pernah dibuka) tapi belum dibersihkan.
        $this->makeNotification($user, readAt: now()->toDateTimeString());

        $html = $this->renderTrigger();

        $this->assertStringContainsString('fi-icon-btn-badge', $html, 'Badge harus tetap ada walaupun notifikasinya sudah terbaca.');
        $this->assertStringContainsString('>1<', preg_replace('/\s+/', '', $html), 'Badge harus menampilkan jumlah notifikasi yang belum di-clear.');
    }

    public function test_badge_is_red_not_the_blue_primary_default(): void
    {
        $user = User::factory()->admin()->create();
        $this->actingAs($user);
        $this->makeNotification($user, readAt: null);

        $html = $this->renderTrigger();

        $this->assertStringContainsString('fi-color-danger', $html);
        $this->assertStringContainsString('--danger-', $html, 'CSS variable warna badge harus dari palet danger (merah).');
        $this->assertStringNotContainsString('--primary-500:', $html, 'Badge tidak boleh lagi memakai warna primary (biru) bawaan Filament.');
    }

    public function test_no_badge_at_all_when_there_is_nothing_left_in_the_list(): void
    {
        $this->actingAs(User::factory()->admin()->create());

        $html = $this->renderTrigger();

        $this->assertStringNotContainsString('fi-icon-btn-badge', $html, 'Tanpa notifikasi tersisa, tidak boleh ada bulatan sama sekali.');
    }

    public function test_badge_counts_only_the_signed_in_users_own_notifications(): void
    {
        $user = User::factory()->admin()->create();
        $orang_lain = User::factory()->admin()->create();

        $this->makeNotification($user, readAt: null);
        $this->makeNotification($orang_lain, readAt: null);
        $this->makeNotification($orang_lain, readAt: null);

        $this->actingAs($user);

        $this->assertStringContainsString('>1<', preg_replace('/\s+/', '', $this->renderTrigger()));
    }

    public function test_notifications_from_other_systems_are_not_counted(): void
    {
        $user = User::factory()->admin()->create();
        $this->actingAs($user);

        // Baris tanpa `format: filament` tidak pernah tampil di panel
        // Filament -- kalau ikut dihitung, badge akan menunjukkan angka
        // yang tidak bisa dihilangkan user dengan tombol "Bersihkan".
        DB::table('notifications')->insert([
            'id' => (string) Str::uuid(),
            'type' => 'App\\Notifications\\Lain',
            'notifiable_type' => $user::class,
            'notifiable_id' => $user->id,
            'data' => json_encode(['body' => 'Bukan notifikasi Filament']),
            'read_at' => null,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->assertStringNotContainsString('fi-icon-btn-badge', $this->renderTrigger());
    }
}
