<?php

namespace App\Providers\Filament;

use Filament\Http\Middleware\Authenticate;
use Filament\Http\Middleware\AuthenticateSession;
use Filament\Http\Middleware\DisableBladeIconComponents;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
use Filament\Enums\ThemeMode;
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
            // UI redesign (2026-09-03): halaman login default Filament
            // (kartu putih terpusat) diganti custom split-screen sesuai
            // referensi desain yang dikasih user -- lihat
            // App\Filament\Pages\Auth\Login untuk alasan kenapa ini
            // butuh subclass (bukan cuma override view), dan
            // resources/views/filament/pages/auth/login.blade.php untuk
            // markup + palet warnanya (sama persis dengan ->colors() di
            // bawah, bukan warna baru).
            ->login(\App\Filament\Pages\Auth\Login::class)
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
            // User minta settingan default dibuat cerah (termasuk login
            // page) -- `->defaultThemeMode(Light)` di bawah TERNYATA
            // tidak cukup: itu cuma "default kalau localStorage kosong",
            // begitu ada apa pun tersimpan di `localStorage.theme`
            // (browser mana pun yang pernah di-toggle ke dark/system
            // sebelumnya -- persis kejadian sebelumnya sesi ini, lihat
            // catatan sidebar/topbar di bawah) itu MENANG, termasuk di
            // halaman login (satu layout dasar yang sama,
            // vendor/filament/filament/resources/views/components/layout/base.blade.php).
            // `->darkMode(false)` MEMATIKAN dark mode sepenuhnya (bukan
            // cuma ganti default) -- base.blade.php punya cabang khusus
            // begitu `hasDarkMode()` false: SELALU
            // `localStorage.setItem('theme', 'light')` di setiap load,
            // apa pun yang tersimpan sebelumnya, ATAU preferensi OS
            // (prefers-color-scheme) -- dan tombol toggle-nya sendiri
            // ikut hilang dari user menu (lihat kondisi
            // `hasDarkMode() && !hasDarkModeForced()` di
            // vendor/filament/filament/resources/views/components/user-menu.blade.php).
            // `->defaultThemeMode(Light)` TETAP dipertahankan di bawah
            // sebagai fallback yang benar kalau suatu saat dark mode
            // diaktifkan lagi.
            ->darkMode(false)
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
            // User minta sidebar dikecilin sedikit -- default Filament
            // 20rem (320px), dikecilin ke 16rem (256px). Pakai
            // ->sidebarWidth() bawaan Filament (bukan CSS override di
            // render hook di bawah) karena ini satu-satunya cara resmi
            // yang juga otomatis update variabel --sidebar-width yang
            // dipakai perhitungan JS sidebar collapse/expand -- override
            // CSS manual berisiko out-of-sync dengan itu.
            ->sidebarWidth('16rem')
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
                        /* Catatan: begitu ->darkMode(false) di atas, class
                           `html.dark` tidak akan pernah lagi ditambahkan
                           Filament ke elemen manapun -- semua rule
                           `html.dark ...` di bawah jadi DORMANT (tidak
                           pernah nyala), bukan dihapus supaya gampang
                           dihidupkan lagi kalau suatu saat dark mode
                           diaktifkan ulang. */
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

                        /* UI redesign — Fase 4: animasi (2026-09-02).
                           Fade+slide-in halus untuk kartu stat/chart/
                           quick-link saat halaman dimuat -- CSS murni,
                           tanpa Alpine/JS tambahan. Chart.js (stat
                           sparkline & doughnut widget) sudah animasi
                           masuk otomatis dari bawaannya sendiri, tidak
                           perlu disentuh di sini. `:nth-child` dipakai
                           untuk stagger ringan (kartu berikutnya nyusul
                           dikit lebih lambat) -- dibatasi 6 supaya tidak
                           perlu daftar tak terbatas, kartu ke-7+ pakai
                           delay yang sama dengan ke-6 (masih terlihat
                           natural, bukan menumpuk course sekaligus). */
                        @keyframes wms-fade-in-up {
                            from { opacity: 0; transform: translateY(8px); }
                            to { opacity: 1; transform: translateY(0); }
                        }

                        .fi-wi-stats-overview-stat,
                        .fi-wi-chart,
                        .wms-animate-in {
                            animation: wms-fade-in-up 0.4s ease-out both;
                        }

                        .fi-wi-stats-overview-stat:nth-child(1), .wms-animate-in:nth-child(1) { animation-delay: 0ms; }
                        .fi-wi-stats-overview-stat:nth-child(2), .wms-animate-in:nth-child(2) { animation-delay: 60ms; }
                        .fi-wi-stats-overview-stat:nth-child(3), .wms-animate-in:nth-child(3) { animation-delay: 120ms; }
                        .fi-wi-stats-overview-stat:nth-child(4), .wms-animate-in:nth-child(4) { animation-delay: 180ms; }
                        .fi-wi-stats-overview-stat:nth-child(5), .wms-animate-in:nth-child(5) { animation-delay: 240ms; }
                        .fi-wi-stats-overview-stat:nth-child(n+6), .wms-animate-in:nth-child(n+6) { animation-delay: 300ms; }

                        @media (prefers-reduced-motion: reduce) {
                            .fi-wi-stats-overview-stat,
                            .fi-wi-chart,
                            .wms-animate-in {
                                animation: none;
                            }
                        }

                        /* UI redesign lanjutan (2026-09-02): user minta
                           judul GRUP menu sidebar (Inbound, Invoicing,
                           Laporan, dst) tebal -- BUKAN sub-menu di
                           bawahnya (Overview, Daftar Cage, dst). Dua
                           class beda di markup Filament: label grup =
                           .fi-sidebar-group-label (font-medium bawaan),
                           label item/sub-menu = .fi-sidebar-item-label
                           (TIDAK disentuh sama sekali di sini). */
                        .fi-sidebar-group-label {
                            font-weight: 700;
                        }

                        /* Bug ditemukan & diperbaiki (2026-09-02, sweep
                           menyeluruh seluruh aplikasi): panel ini TIDAK
                           punya build Tailwind sendiri yang men-scan file
                           blade kita -- CSS yang dimuat (vendor/filament/filament/dist/theme.css)
                           di-compile dari SOURCE FILAMENT SENDIRI saat
                           mereka build package-nya. Class Tailwind literal
                           yang kita tulis di blade kita (mis. bg-danger-500,
                           text-warning-600, h-2) TIDAK otomatis dapat CSS
                           kecuali KEBETULAN persis sama dengan class yang
                           Filament sendiri pakai di komponennya -- kalau
                           tidak, HTML-nya tetap ada tapi TIDAK ADA gaya
                           sama sekali (silent no-op, bukan error). Beberapa
                           halaman (scan-putaway, putaway-overview,
                           laporan-okupansi, laporan-inbound) kena ini --
                           dipindah ke inline style pakai CSS variable warna
                           yang Filament SUNGGUHAN selalu inject
                           (--primary-500 dkk, lihat ->colors() di atas),
                           bukan utility class yang bergantung compiled CSS
                           bundle. `.wms-reason-option` di bawah untuk kasus
                           yang butuh state `:checked` (radio alasan
                           override di scan-putaway) -- CSS native
                           `:has()`, tidak butuh Alpine/JS tambahan. */
                        .wms-reason-option:has(:checked) {
                            border-color: rgb(var(--warning-500));
                            background-color: rgb(var(--warning-100));
                        }

                        /* Bug ditemukan & diperbaiki (2026-09-02, sweep
                           menyeluruh): SEMUA 6 halaman Overview pakai
                           class `hover:ring-primary-500` di kartu quick-
                           link -- class itu JUGA tidak ada di compiled
                           CSS (sama akar masalah dengan catatan di atas),
                           jadi efek hover ring oranye di kartu-kartu itu
                           TIDAK PERNAH nyala sejak awal dibuat. Base
                           `.ring-1` Filament SUDAH mereferensi variable
                           `--tw-ring-color` bawaan Tailwind (dicek
                           langsung di compiled CSS-nya) -- cukup override
                           variable itu saja saat hover, tidak perlu
                           utility class baru buat box-shadow-nya sendiri.
                           Class di blade diganti `wms-hover-ring-primary`
                           (nama polos, bukan sintaks Tailwind `hover:`,
                           supaya jelas ini rule CSS kita sendiri). */
                        .wms-hover-ring-primary:hover {
                            --tw-ring-color: rgb(var(--primary-500));
                        }

                        /* Bug ditemukan & diperbaiki (2026-09-02, sweep
                           menyeluruh): `focus:ring-primary-500` di
                           barcode-scan-input.blade.php (input HID/manual
                           utama scan cage/lokasi, DIPAKAI DI SEMUA halaman
                           Scan -- Putaway/Pick/Gate-Out) juga tidak ada di
                           compiled CSS -- ring fokus oranye tidak pernah
                           nyala. Beda dari `.wms-hover-ring-primary` di
                           atas (yang numpang di --tw-ring-color milik
                           `.ring-1` Filament yang sudah ada), di sini
                           dibuat mandiri (box-shadow sendiri, tidak
                           bergantung utility ring lain ada atau tidak --
                           salah satu titik pakai, select kamera, bahkan
                           TIDAK PUNYA utility ring/width apa pun sebagai
                           dasar). */
                        .wms-focus-ring-primary:focus {
                            outline: none;
                            box-shadow: 0 0 0 2px rgb(var(--primary-500));
                        }

                        /* Bug ditemukan & diperbaiki (2026-09-02, sweep
                           menyeluruh): `bg-primary-50` (tint krem-oranye
                           muda buat kotak ikon) dipakai di 3 file
                           (master-data-overview, scan-pick, scan-putaway)
                           -- class itu juga tidak ada di compiled CSS,
                           sama akar masalah. Satu class dipakai bareng
                           daripada inline style berulang di tiap file. */
                        .wms-bg-primary-tint {
                            background-color: rgb(var(--primary-50));
                        }
                    </style>
                    HTML,
            )
            ->discoverResources(in: app_path('Filament/Resources'), for: 'App\\Filament\\Resources')
            // UI redesign Fase 2 (2026-09-02): `->pages([Pages\Dashboard::class])`
            // eksplisit (Dashboard bawaan Filament, dari vendor) DIHAPUS
            // -- diganti `App\Filament\Pages\Dashboard` (cuma nambah
            // getSubheading(), lihat file-nya) yang otomatis kepasang
            // lewat discoverPages() di bawah (sama seperti semua Page
            // custom lain di folder ini, TIDAK didaftar manual satu-satu).
            // SENGAJA TIDAK keduanya sekaligus -- dua class beda dengan
            // routePath '/' yang sama akan tabrakan.
            ->discoverPages(in: app_path('Filament/Pages'), for: 'App\\Filament\\Pages')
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
