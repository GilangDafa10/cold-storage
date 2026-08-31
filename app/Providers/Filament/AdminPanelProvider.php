<?php

namespace App\Providers\Filament;

use Filament\Http\Middleware\Authenticate;
use Filament\Http\Middleware\AuthenticateSession;
use Filament\Http\Middleware\DisableBladeIconComponents;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
use Filament\Pages;
use Filament\Panel;
use Filament\PanelProvider;
use Filament\Support\Colors\Color;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\VerifyCsrfToken;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\View\Middleware\ShareErrorsFromSession;

class AdminPanelProvider extends PanelProvider
{
    public function panel(Panel $panel): Panel
    {
        return $panel
            ->default()
            ->id('admin')
            ->path('cold-storage/admin')
            ->login()
            ->colors([
                'primary' => Color::Amber,
            ])
            ->discoverResources(in: app_path('Filament/Resources'), for: 'App\\Filament\\Resources')
            ->discoverPages(in: app_path('Filament/Pages'), for: 'App\\Filament\\Pages')
            ->pages([
                Pages\Dashboard::class,
            ])
            // Filament's ExportAction/ImportAction (Laporan export Excel,
            // import CSV Lokasi, dan export Filament lain di sisi B) kirim
            // notifikasi selesai lewat sendToDatabase() begitu queue
            // connection bukan 'sync' -- tanpa databaseNotifications() di
            // sini, notifikasi itu TETAP TERSIMPAN di tabel `notifications`
            // (lihat migrasi baru + GuardedDelete tidak terkait) tapi user
            // tidak akan pernah melihatnya sama sekali, tidak ada bell icon
            // di panel. Lapis ketiga dari bug test-dev-a.md #12 (queue
            // worker tidak jalan -> tabel notifications hilang -> panel
            // tidak render notifikasinya sama sekali).
            ->databaseNotifications()
            // Review #1 T-3 (2026-08-31): Dashboard dulu tampil widget
            // bawaan Filament (kartu "Welcome" + kartu branding
            // "filament v3.3.54" berlink Documentation/GitHub) -- branding
            // framework yang sebaiknya tidak dilihat pemilik proyek.
            // OperationalOverviewWidget & StockByCustomerWidget (isi
            // sungguhan Dashboard: total cage, okupansi, inbound/outbound
            // hari ini, expiry, berat per customer -- prd.md §5.5) sudah
            // otomatis kepasang lewat discoverWidgets() di atas, tidak
            // perlu didaftarkan manual lagi di sini.
            ->discoverWidgets(in: app_path('Filament/Widgets'), for: 'App\\Filament\\Widgets')
            ->middleware([
                EncryptCookies::class,
                AddQueuedCookiesToResponse::class,
                StartSession::class,
                AuthenticateSession::class,
                ShareErrorsFromSession::class,
                VerifyCsrfToken::class,
                SubstituteBindings::class,
                DisableBladeIconComponents::class,
                DispatchServingFilamentEvent::class,
            ])
            ->authMiddleware([
                Authenticate::class,
            ]);
    }
}
