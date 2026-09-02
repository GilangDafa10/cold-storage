<?php

namespace App\Providers\Filament;

use Filament\Http\Middleware\Authenticate;
use Filament\Http\Middleware\AuthenticateSession;
use Filament\Http\Middleware\DisableBladeIconComponents;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
use Filament\Enums\ThemeMode;
use Filament\Pages;
use Filament\Panel;
use Filament\PanelProvider;
use Filament\Support\Colors\Color;
use Filament\Support\Enums\MaxWidth;
use Filament\View\PanelsRenderHook;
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
            // UI redesign (2026-09-02): permintaan user -- palet warna
            // terinspirasi dari logo "AB FRESH" (referensi visual saja,
            // BUKAN branding yang dipakai/ditampilkan di aplikasi -- lihat
            // catatan T-8 soal label cage: nama/logo AB FRESH sengaja tidak
            // pernah dicopy ke produk, cuma jadi inspirasi layout/warna).
            // Oranye segar dari sisi jeruk logo (primary), hijau daun dari
            // sisi leaf (success). 'warning' sengaja TETAP Amber (primary
            // sudah pindah dari Amber, supaya kedua warna tetap beda &
            // tidak tabrakan makna). 'gray' dipindah ke Stone -- nuansa
            // krem hangat, mendekati sidebar reference (Waroeng Command
            // Center) tanpa perlu custom Tailwind theme/build.
            ->colors([
                'primary' => Color::hex('#F2994A'),
                'success' => Color::hex('#5B9A3B'),
                'warning' => Color::Amber,
                'danger' => Color::Red,
                'info' => Color::Blue,
                'gray' => Color::Stone,
            ])
            ->font('Plus Jakarta Sans')
            ->defaultThemeMode(ThemeMode::Light)
            // UI redesign lanjutan (2026-09-02): user lapor banyak ruang
            // kosong di kanan-kiri form/tabel di layar lebar -- Filament
            // SECARA DEFAULT membatasi lebar konten tiap halaman ke
            // max-w-7xl (1280px, lihat vendor/filament/filament/resources/
            // views/components/layout/index.blade.php) terlepas dari lebar
            // browser, jadi di monitor >1280px selalu ada margin kosong
            // simetris kiri-kanan -- BUKAN masalah padding form per halaman
            // (Penimbangan & halaman lain tidak override apa pun sendiri).
            // ->maxContentWidth(Full) berlaku panel-wide, konsisten di
            // semua Page/Resource sekaligus -- gutter px-4 md:px-6 lg:px-8
            // bawaan tetap ada (bukan mepet ke tepi browser).
            ->maxContentWidth(MaxWidth::Full)
            // UI redesign lanjutan (2026-09-02): user minta background
            // sidebar dibedakan dari background halaman utama -- secara
            // default Filament v3 SENGAJA membuat sidebar `lg:bg-transparent`
            // di layar desktop (menyatu dengan `body` yang bg-gray-50/
            // Stone-50), jadi warna 'gray' custom di atas saja tidak cukup
            // untuk memisahkan keduanya secara visual. `->colors()` tidak
            // punya key terpisah untuk "sidebar background", jadi override
            // lewat inline <style> di HEAD_END (masih tanpa custom Tailwind/
            // Vite build, sama seperti pendekatan colors/font di atas) --
            // dipasang di HEAD_END supaya urutan cascade-nya SETELAH
            // stylesheet Filament bawaan, jadi override-nya konsisten menang
            // tanpa perlu !important di semua rule.
            ->renderHook(
                PanelsRenderHook::HEAD_END,
                fn (): string => <<<'HTML'
                    <style>
                        .fi-sidebar {
                            background-color: #F6EFE0;
                            border-inline-end: 1px solid rgba(28, 25, 23, 0.08);
                        }

                        html.dark .fi-sidebar {
                            background-color: #1F1A15;
                            border-inline-end: 1px solid rgba(255, 255, 255, 0.06);
                        }

                        /* UI redesign lanjutan (2026-09-02): user lapor
                           box logo "WMS Cold Storage" di atas sidebar
                           kelihatan beda warna dari sidebar-nya sendiri --
                           .fi-sidebar-header itu elemen TERPISAH dari
                           .fi-sidebar (lihat vendor/filament/filament/
                           resources/views/components/sidebar/index.blade.php),
                           dengan bg-white eksplisit sendiri + ring/shadow
                           pemisah, tidak otomatis ikut warna override
                           sidebar di atas. Disamakan ke krem yang sama +
                           border bawah (ganti ring) supaya menyatu, bukan
                           kotak terpisah. */
                        .fi-sidebar-header {
                            background-color: #F6EFE0;
                            box-shadow: none;
                            border-bottom: 1px solid rgba(28, 25, 23, 0.08);
                        }

                        html.dark .fi-sidebar-header {
                            background-color: #1F1A15;
                            border-bottom: 1px solid rgba(255, 255, 255, 0.06);
                        }

                        /* UI redesign — topbar (2026-09-02): bar default
                           Filament (ring-1 ring-gray-950/5 shadow-sm)
                           kelihatan flat/menempel rata dengan konten di
                           bawahnya -- kasih depth (shadow lembut) & garis
                           pemisah hangat, konsisten dengan border sidebar
                           di atas, supaya kelihatan sebagai elemen
                           terpisah, bukan menyatu ke halaman. */
                        .fi-topbar > nav {
                            border-bottom: 1px solid rgba(28, 25, 23, 0.08);
                            box-shadow: 0 4px 16px -8px rgba(28, 25, 23, 0.12);
                        }

                        html.dark .fi-topbar > nav {
                            border-bottom: 1px solid rgba(255, 255, 255, 0.06);
                            box-shadow: 0 4px 16px -8px rgba(0, 0, 0, 0.4);
                        }
                    </style>
                    HTML,
            )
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
