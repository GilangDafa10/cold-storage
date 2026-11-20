<?php

namespace Tests\Feature;

use App\Filament\Exports\CageExporter;
use App\Filament\Support\NotificationSummary;
use App\Models\User;
use Filament\Actions\Exports\Enums\ExportFormat;
use Filament\Actions\Exports\Models\Export;
use Filament\Facades\Filament;
use Filament\Livewire\DatabaseNotifications;
use Filament\Notifications\Actions\Action;
use Filament\Notifications\DatabaseNotification;
use Filament\Notifications\Notification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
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

    public function test_popover_is_text_only_and_only_exposes_the_current_users_records(): void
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
            ->assertDontSeeHtml('wire:click="markAllNotificationsAsRead"')
            ->assertDontSeeHtml('wire:click="clearNotifications"')
            ->assertDontSeeHtml('wms-notifications-close')
            ->call('markAllNotificationsAsRead');
        $this->assertSame(0, $user->unreadNotifications()->count());
        $this->assertSame(1, $other->unreadNotifications()->count());
        $component->call('clearNotifications')->assertSeeHtml('wms-notifications-empty');
        $this->assertSame(0, $user->notifications()->count());
        $this->assertSame(1, $other->notifications()->count());
    }

    public function test_export_notifications_keep_short_text_without_download_actions(): void
    {
        $user = User::factory()->admin()->create();
        $user->notifications()->create([
            'id' => (string) Str::uuid(),
            'type' => DatabaseNotification::class,
            'data' => Notification::make()->title('Export selesai')
                ->body('Export e-Faktur selesai, 22 baris berhasil diekspor. 2 baris gagal diekspor.')
                ->actions([Action::make('download_csv')->label('Unduh .csv')->url('/filament/exports/1/download?format=csv')])
                ->getDatabaseMessage(),
        ]);
        $this->actingAs($user);

        $component = Livewire::test(DatabaseNotifications::class)
            ->assertSee('Ekspor e-Faktur selesai · 22 baris · 2 gagal')
            ->assertDontSee('Unduh .csv')
            ->assertDontSee('Unduh CSV')
            ->assertDontSeeHtml('href="/filament/exports/1/download?format=csv"');
        $html = $component->html();
        $document = new \DOMDocument;
        $document->loadHTML($html, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
        $xpath = new \DOMXPath($document);
        $this->assertSame(0, $xpath->query('//*[@id="kent-database-notifications"]//button')->length);
        $this->assertSame(0, $xpath->query('//*[@id="kent-database-notifications"]//a')->length);
    }

    public function test_downloads_preserve_signed_native_urls_and_reject_external_or_unrelated_links(): void
    {
        $url = '/cold-storage/filament/exports/42/download?format=xlsx&expires=123&signature=abc';
        $this->assertSame([['url' => $url, 'label' => 'Unduh XLSX']], NotificationSummary::downloads([
            'actions' => [['actions' => [
                ['name' => 'download_xlsx', 'url' => $url],
                ['name' => 'download_duplicate', 'url' => $url],
                ['name' => 'view', 'url' => '/cold-storage/admin/invoices'],
            ]]],
        ]));
        foreach (['javascript:alert(1)', '//evil.test/exports/1/download', 'https://evil.test/exports/1/download', '/cold-storage/admin/invoices', '/reports/export.csv'] as $url) {
            $this->assertSame([], NotificationSummary::downloads(['actions' => [['name' => 'download_csv', 'url' => $url]]]));
        }
        $this->assertSame([['url' => '/filament/imports/7/failed-rows/download', 'label' => 'Unduh baris gagal']], NotificationSummary::downloads([
            'actions' => [['name' => 'download', 'url' => '/filament/imports/7/failed-rows/download']],
        ]));
    }

    public function test_hidden_export_action_preserves_download_authorization(): void
    {
        $user = User::factory()->admin()->create();
        $this->actingAs($user);
        Storage::fake('local');
        $export = Export::create([
            'file_disk' => 'local', 'file_name' => 'download-regression',
            'exporter' => CageExporter::class,
            'user_id' => $user->id, 'total_rows' => 1, 'successful_rows' => 1, 'completed_at' => now(),
        ]);
        $disk = $export->getFileDisk();
        $disk->put($export->getFileDirectory().'/headers.csv', "Kode\n");
        $disk->put($export->getFileDirectory().'/0001.csv', "A-0001\n");
        $action = ExportFormat::Csv->getDownloadNotificationAction($export);
        $user->notifications()->create([
            'id' => (string) Str::uuid(), 'type' => DatabaseNotification::class,
            'data' => Notification::make()->title('Export selesai')->actions([$action])->getDatabaseMessage(),
        ]);
        Livewire::test(DatabaseNotifications::class)->assertDontSee('Unduh CSV')->assertDontSeeHtml('href="'.e($action->getUrl()).'"');
        $this->get($action->getUrl())->assertOk()->assertDownload('download-regression.csv')->assertStreamedContent("Kode\nA-0001\n");
        $this->actingAs(User::factory()->admin()->create())->get($action->getUrl())->assertForbidden();
    }

    public function test_non_export_notifications_are_also_information_only(): void
    {
        $user = User::factory()->admin()->create();
        $url = '/cold-storage/admin/invoices?invoice=42';
        $user->notifications()->create([
            'id' => (string) Str::uuid(),
            'type' => DatabaseNotification::class,
            'created_at' => Carbon::parse('2026-11-20 03:15:00+00:00')->timezone(config('app.timezone')),
            'data' => Notification::make()->title('Invoice telah terbit')
                ->actions([Action::make('view')->label('Lihat invoice')->url($url)])
                ->getDatabaseMessage(),
        ]);
        $this->actingAs($user);

        Livewire::test(DatabaseNotifications::class)
            ->assertDontSeeHtml('href="'.$url.'"')
            ->assertSee('Invoice telah terbit')
            ->assertSee('20 Nov, 10:15')
            ->assertSeeHtml('class="wms-notification-row"')
            ->assertDontSee('Lihat invoice');
    }

    public function test_summary_escapes_html_and_keeps_a_message_when_there_is_no_body(): void
    {
        $this->assertSame('Invoice telah terbit', NotificationSummary::message(['title' => '<b>Invoice</b> telah terbit']));
        $this->assertSame('Kode A & B tersimpan', NotificationSummary::message(['body' => 'Kode A &amp; B tersimpan']));
        $this->assertSame('Notifikasi baru', NotificationSummary::message([]));
        $this->assertSame('Ekspor selesai · 1,200 baris', NotificationSummary::message([
            'title' => 'Export selesai', 'body' => 'Export selesai, 1,200 baris berhasil diekspor.',
        ]));
    }

    public function test_destination_skips_downloads_unsafe_urls_and_searches_grouped_actions(): void
    {
        foreach (['javascript:alert(1)', '//evil.test/admin', 'https://evil.test/admin', '/filament/exports/1/download?format=xlsx', '/filament/imports/1/failed-rows/download', '/reports/export.csv'] as $url) {
            $this->assertNull(NotificationSummary::destination(['url' => $url]), $url);
        }
        $this->assertNull(NotificationSummary::destination(['actions' => [['name' => 'download_csv', 'url' => '/file']]]));
        $this->assertSame('/cold-storage/admin/inbound-orders/42', NotificationSummary::destination([
            'actions' => [['actions' => [
                ['name' => 'download_xlsx', 'url' => '/file'],
                ['name' => 'view', 'url' => '/cold-storage/admin/inbound-orders/42'],
            ]]],
        ]));
        $this->assertSame('http://localhost/cold-storage/admin/invoices', NotificationSummary::destination(['url' => 'http://localhost/cold-storage/admin/invoices']));
    }
}
