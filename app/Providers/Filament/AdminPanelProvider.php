<?php

namespace App\Providers\Filament;

use App\Filament\Pages\Auth\Login;
use App\Filament\Resources\InboundOrderResource\Pages\CreateInboundOrder;
use App\Filament\Resources\InboundOrderResource\Pages\EditInboundOrder;
use Filament\Enums\ThemeMode;
use Filament\Http\Middleware\Authenticate;
use Filament\Http\Middleware\AuthenticateSession;
use Filament\Http\Middleware\DisableBladeIconComponents;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
use Filament\Navigation\NavigationGroup;
use Filament\Panel;
use Filament\PanelProvider;
use Filament\Support\Colors\Color;
use Filament\Support\Enums\MaxWidth;
use Filament\Tables\Actions\ExportAction;
use Filament\Tables\Actions\ImportAction;
use Filament\View\PanelsRenderHook;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\VerifyCsrfToken;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\HtmlString;
use Illuminate\View\Middleware\ShareErrorsFromSession;

class AdminPanelProvider extends PanelProvider
{
    /**
     * Review 3 S9 (2026-09-08): tombol Ekspor/Batal di modal Export
     * jatuh di bawah layar begitu daftar kolomnya panjang & tinggi
     * jendela pendek (800px) -- Filament SUDAH punya solusi resmi untuk
     * ini, `->stickyModalFooter()` (lihat vendor/filament/actions/src/Concerns/CanOpenModal.php,
     * defaultnya sengaja HANYA aktif untuk modal gaya slide-over, bukan
     * modal biasa yang dipakai ExportAction di app ini). `configureUsing()`
     * di sini (bukan diulang manual di tiap pemakaian ->exporter() satu-
     * satu, ada belasan titik di app ini) berlaku GLOBAL ke SEMUA
     * instance ExportAction/ImportAction di panel ini sekaligus --
     * termasuk yang ditambahkan nanti, tanpa perlu diingat-ingat lagi.
     * Import (Lokasi CSV) ikut disertakan -- pola bug yang SAMA persis
     * (form panjang, modal biasa bukan slide-over), belum ada laporan
     * tapi tidak ada alasan menunggu sampai dilaporkan terpisah.
     */
    public function boot(): void
    {
        ExportAction::configureUsing(fn (ExportAction $action) => $action->stickyModalFooter());
        ImportAction::configureUsing(fn (ImportAction $action) => $action->stickyModalFooter());
    }

    public function panel(Panel $panel): Panel
    {
        return $panel
            ->default()
            ->id('admin')
            ->spa()
            ->renderHook(PanelsRenderHook::BODY_END, fn () => view('filament.partials.session-recovery'))
            ->path('cold-storage/admin')
            // UI redesign (2026-09-03): halaman login default Filament
            // (kartu putih terpusat) diganti custom split-screen sesuai
            // referensi desain yang dikasih user -- lihat
            // App\Filament\Pages\Auth\Login untuk alasan kenapa ini
            // butuh subclass (bukan cuma override view), dan
            // resources/views/filament/pages/auth/login.blade.php untuk
            // markup + palet warnanya (sama persis dengan ->colors() di
            // bawah, bukan warna baru).
            ->login(Login::class)
            // Rebrand (2026-09-03): user kasih logo asli perusahaan (PT
            // Ocean Mega Persada, lihat public/images/logo-ocean-mega-persada.png
            // -- file 55x55px yang di-drop user langsung, BUKAN aset yang
            // digambar ulang) + dokumen handover "Ocean AI Management
            // System" (ocean.getcore.id, sistem lain milik klien yang sama,
            // dibangun tim yang sama) sebagai acuan tampilan & warna --
            // MENGGANTIKAN SEPENUHNYA palet oranye/krem "AB FRESH" 2026-09-02
            // (yang memang cuma referensi visual sementara, bukan branding
            // final -- lihat riwayat komentar sebelumnya di git blame kalau
            // perlu). Warna di bawah BUKAN tebakan -- di-sample langsung
            // (Pillow, per-pixel) dari screenshot asli di PDF handover:
            // primary #0A5CA8 dari tombol "Masuk" & item sidebar aktif,
            // sidebar #071C31 dari background sidebar (lihat renderHook di
            // bawah). Filament men-generate skala 50-950 dari SATU hex
            // (Color::hex()) -- dicek lewat tinker, hasil shade 500 PERSIS
            // #0a5ca8 (sample asli) dan shade 950 hampir identik dengan
            // #071C31 (sidebar asli) -- bukti hex seed-nya akurat, bukan
            // kebetulan cocok.
            //
            // 'gray' pindah dari Stone (krem, cocok untuk tema oranye
            // sebelumnya) ke Slate -- abu-abu SEJUK yang senada biru/navy,
            // Slate-50 (#F8FAFC) juga dekat dengan warna background utama
            // yang di-sample dari referensi (#F2F6F9/#F4FAFE).
            //
            // 'success' pindah dari hijau zaitun #5B9A3B (turunan logo AB
            // FRESH lama) ke Emerald -- hijau lebih bersih, lebih umum
            // dipakai berdampingan dengan navy/biru di dashboard modern
            // (sesuai gaya referensi, badge "Aktif" di halaman Users&Roles).
            //
            // 'info' SENGAJA dipindah dari Blue (Tailwind default) ke Cyan
            // -- begitu 'primary' sendiri jadi biru (#0A5CA8), badge info
            // yang juga biru akan nyaris tidak beda dari tombol/nav aktif.
            // Cyan dipilih bukan asal beda -- itu warna SEKUNDER yang
            // benar-benar ada di logo asli (#02BCEF, di-sample langsung
            // dari file PNG-nya), jadi tetap konsisten dengan identitas
            // perusahaan, bukan warna baru yang dikarang.
            //
            // 'warning' (Amber) & 'danger' (Red) TIDAK diubah -- warna
            // semantik standar, tidak terikat ke identitas merek manapun,
            // referensi baru tidak memberi alasan untuk menggantinya.
            ->colors([
                'primary' => Color::hex('#0A5CA8'),
                'success' => Color::Emerald,
                'warning' => Color::Amber,
                'danger' => Color::Red,
                'info' => Color::Cyan,
                'gray' => Color::Slate,
            ])
            // Revisi (2026-09-04, user: "gausah pake logo dan hapus nama
            // PT nya, aku disuruh revisi, harusnya ini Warehouse
            // Management System aja... jadi bebas"): rebrand ke "PT.
            // Ocean Mega Persada" + logo asli (2026-09-03, lihat git blame
            // untuk detail lengkapnya kalau perlu) DIBATALKAN atas
            // instruksi user -- app ini balik jadi identitas GENERIK,
            // tidak terikat ke perusahaan klien tertentu.
            //
            // Nama brand generik: "Warehouse Management System" -- persis
            // permintaan user, bukan nama sistem/perusahaan tertentu.
            //
            // Brand mark ikon (2026-09-08, permintaan user, kasih
            // screenshot referensi: kotak ikon rounded biru + teks di
            // sampingnya): `->brandLogo()` diaktifkan LAGI di sini, TAPI
            // beda total dari yang dicabut 2026-09-04 -- dulu itu logo
            // PERUSAHAAN sungguhan (Ocean Mega Persada, file gambar
            // asli), yang ini Htmlable generik (resources/views/filament/
            // brand-mark.blade.php, ikon heroicon-o-archive-box biasa +
            // teks $brandName yang SAMA) -- user eksplisit menegaskan
            // ulang saat re-request ini ("jangan pake logo yang tu, itu
            // ga ada hubungannya", merujuk ke file logo lama yang sempat
            // dikira mau dipakai lagi). Tetap generik, tidak melanggar
            // keputusan 2026-09-04. `->brandLogoHeight('auto')` -- default
            // Filament 1.5rem terlalu pendek untuk kotak ikon + 2 baris
            // teks, `auto` biar tingginya ngikut konten wrapper Htmlable
            // (lihat vendor/filament/filament/resources/views/components/
            // logo.blade.php -- height itu cuma inline style di div
            // pembungkus, bukan constraint keras ke isi Htmlable-nya).
            // Styling detail (warna, ukuran kotak ikon) ada di render hook
            // HEAD_END di bawah, class `wms-brand-mark-*`.
            ->brandName('PT Kent Coldstorage Jakarta')
            ->brandLogo(fn () => new HtmlString(view('filament.brand-mark')->render()))
            ->brandLogoHeight('auto')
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
            // Review 3 K3 (2026-09-08): reviewer eksternal ketemu bug --
            // di kunjungan PERTAMA (localStorage benar-benar kosong,
            // belum pernah ada preferensi tersimpan), sidebar drawer
            // langsung tampil TERBUKA menutupi seluruh layar di HP (viewport
            // 390px). Root cause dikonfirmasi langsung di compiled JS
            // Filament (public/js/filament/filament/app.js, dicompress dari
            // vendor/filament/filament -- BUKAN kode custom project ini):
            // Alpine store 'sidebar' precis begini --
            //   isOpen: window.Alpine.$persist(true).as('isOpen')
            // Default AWAL `true`, dan kuncinya SATU (`isOpen`) DIPAKAI
            // BERSAMA desktop & mobile -- wajar untuk desktop (sidebar
            // permanen terbuka), tapi salah untuk mobile (harusnya
            // drawer, tertutup sampai user sengaja buka lewat hamburger).
            // Justru Forklift Driver & Gate/Security -- role yang PALING
            // SERING pakai HP -- paling parah kena.
            //
            // Fix: TIDAK mengubah/nge-patch file vendor/compiled JS
            // (bakal ke-timpa lagi tiap `php artisan filament:assets` atau
            // `composer update`) -- pre-seed nilai localStorage-nya
            // LEBIH DULU, sebelum Alpine ($persist plugin) sempat membaca
            // key itu. HEAD_START (paling awal, sebelum tag <script> Alpine
            // Filament sendiri dirender) + <script> SINKRON biasa (bukan
            // Alpine/x-data apa pun -- justru harus jalan SEBELUM Alpine
            // ada) supaya localStorage sudah berisi 'false' pas Alpine
            // baru pertama kali baca -- tidak ada "flash" drawer kebuka
            // lalu ke-tutup lagi, karena Alpine tidak pernah lihat nilai
            // `true` sama sekali di kunjungan pertama itu.
            //
            // Breakpoint `lg` (1024px) dipilih SAMA PERSIS dengan yang
            // dipakai Filament sendiri buat nge-switch overlay drawer vs
            // sidebar permanen (lihat class `lg:hidden` di
            // fi-sidebar-close-overlay, resources/views/vendor/filament-panels/
            // components/layout/index.blade.php) -- konsisten dengan titik
            // breakpoint yang SUDAH dipakai Filament, bukan angka baru.
            //
            // `localStorage.getItem('isOpen') === null` (bukan langsung set
            // 'false' tanpa syarat) SENGAJA supaya kalau user SUDAH PERNAH
            // buka aplikasi ini sebelumnya (localStorage sudah ada
            // preferensi tersimpan, apa pun isinya -- 'true' karena sengaja
            // dibuka manual, atau 'false' dari fix ini sendiri di kunjungan
            // sebelumnya), preferensi itu DIHORMATI, tidak ditimpa paksa.
            // Cuma kunjungan PERTAMA (localStorage kosong total) yang kena
            // default mobile-aware ini.
            ->renderHook(
                PanelsRenderHook::HEAD_START,
                fn (): string => <<<'HTML'
                    <script>
                        (function () {
                            try {
                                if (window.innerWidth < 1024 && localStorage.getItem('isOpen') === null) {
                                    localStorage.setItem('isOpen', 'false');
                                }
                            } catch (e) {
                                /* localStorage bisa saja diblokir (mode privat dkk) -- diam saja, fallback ke perilaku Filament default. */
                            }
                        })();
                    </script>
                    HTML,
            )
            ->renderHook(
                PanelsRenderHook::PAGE_START,
                fn (): string => Blade::render('<x-inbound-tabs active="orders" />'),
                scopes: [
                    EditInboundOrder::class,
                    CreateInboundOrder::class,
                ],
            )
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
                        /* Audit 14/10: operational navigation and handheld content. */
                        .wms-inbound-nav { max-width: 44rem; }
                        .wms-inbound-nav .fi-tabs {
                            display: grid;
                            grid-template-columns: repeat(var(--inbound-tab-count), minmax(0, 1fr));
                            width: 100%;
                        }
                        .wms-inbound-nav .fi-tabs-item {
                            min-height: 44px;
                            padding: 0.5rem;
                            justify-content: center;
                            border-bottom: 2px solid transparent;
                        }
                        .wms-inbound-nav .fi-tabs-item[aria-current="page"] {
                            background: rgb(var(--primary-50));
                            border-bottom-color: rgb(var(--primary-700));
                        }
                        .wms-inbound-nav .fi-tabs-item-label { white-space: normal; text-align: center; }
                        .wms-tab-desktop { display: none; }
                        .wms-tab-mobile { display: inline; }
                        .wms-pick-mobile { display: grid; gap: 1rem; }
                        .wms-pick-card {
                            border: 1px solid rgb(var(--gray-200));
                            border-radius: 0.75rem;
                            padding: 1rem;
                            background: #fff;
                        }
                        .wms-pick-card-header { display: flex; gap: 1rem; justify-content: space-between; align-items: start; }
                        .wms-pick-card-code { font-size: 1rem; font-weight: 700; color: rgb(var(--primary-700)); }
                        .wms-pick-card-qty { text-align: right; flex-shrink: 0; font-variant-numeric: tabular-nums; }
                        .wms-pick-card-qty strong { display: block; font-size: 1.25rem; }
                        .wms-pick-card-detail { display: grid; gap: 0.75rem; margin: 1rem 0; font-size: 0.875rem; }
                        .wms-pick-card-detail dt { color: rgb(var(--gray-600)); margin-bottom: 0.125rem; }
                        .wms-pick-card-detail dd { margin: 0; overflow-wrap: anywhere; }
                        .wms-pick-card-detail .wms-pick-group { font-weight: 600; }
                        .wms-pick-card-action { min-height: 44px; }
                        .wms-pick-table .fi-ta-content { display: none; }
                        .wms-operational-code { white-space: nowrap; }
                        .wms-scan-secondary-action {
                            min-height: 44px;
                            padding: 0.5rem 0.75rem;
                            border: 1px solid rgb(var(--gray-300));
                            border-radius: 0.5rem;
                            font-size: 0.875rem;
                            color: rgb(var(--gray-700));
                        }
                        .wms-scan-table th, .wms-scan-table td { padding: 0.625rem 0.5rem; }
                        @media (min-width: 640px) {
                            .wms-tab-desktop { display: inline; }
                            .wms-tab-mobile { display: none; }
                            .wms-inbound-nav .fi-tabs-item { padding: 0.625rem 1rem; }
                            .wms-scan-table th, .wms-scan-table td { padding: 0.5rem 1rem; }
                        }
                        @media (min-width: 768px) {
                            .wms-pick-mobile { display: none; }
                            .wms-pick-table .fi-ta-content { display: block; }
                        }
                        @media (max-width: 767px) {
                            .fi-ta .fi-ta-actions-cell, .fi-ta .fi-ta-actions-header-cell {
                                position: static;
                                box-shadow: none;
                            }
                        }
                        /* Catatan: begitu ->darkMode(false) di atas, class
                           `html.dark` tidak akan pernah lagi ditambahkan
                           Filament ke elemen manapun -- semua rule
                           `html.dark ...` di bawah jadi DORMANT (tidak
                           pernah nyala), bukan dihapus supaya gampang
                           dihidupkan lagi kalau suatu saat dark mode
                           diaktifkan ulang. */
                        .fi-sidebar {
                            background-color: #071C31;
                            border-inline-end: 1px solid rgba(255, 255, 255, 0.08);
                        }

                        html.dark .fi-sidebar {
                            background-color: #071C31;
                            border-inline-end: 1px solid rgba(255, 255, 255, 0.08);
                        }

                        /* Rebrand (2026-09-03): sidebar sekarang SELALU
                           navy gelap (bukan krem lagi) -- tapi warna teks
                           bawaan Filament untuk item/grup sidebar (lihat
                           vendor/filament/filament/resources/views/
                           components/sidebar/item.blade.php & group.blade.php)
                           di-hardcode `text-gray-700`/`text-gray-500` untuk
                           mode terang, cuma pindah ke abu-abu terang lewat
                           varian `dark:text-*` -- yang TIDAK PERNAH nyala
                           di app ini (->darkMode(false)). Tanpa override di
                           bawah, label & ikon sidebar bakal abu-abu GELAP di
                           atas latar navy GELAP -- nyaris tidak kebaca, bug
                           kontras yang sama persis dengan yang sudah
                           didokumentasikan di redesign login (kenapa
                           <x-filament-panels::logo> tidak dipakai langsung
                           di panel gelap).

                           Item aktif juga diganti dari pola bawaan Filament
                           (teks berwarna primary + background abu-abu muda
                           nyaris putih, `bg-gray-100`) ke pil solid biru
                           dengan teks putih -- background abu-abu muda
                           bawaan akan jadi kotak putih mencolok di atas
                           navy, TIDAK sesuai referensi (item aktif di
                           referensi = pil biru solid, teks putih, lihat
                           screenshot Executive Overview/Users & Roles di
                           PDF handover). */
                        .fi-sidebar-item-label {
                            color: rgba(226, 232, 240, 0.82) !important;
                            white-space: normal;
                            overflow: visible;
                            text-overflow: clip;
                            line-height: 1.4;
                        }

                        .fi-sidebar-item-icon {
                            color: rgba(226, 232, 240, 0.55) !important;
                        }

                        .fi-sidebar-item-button:hover,
                        .fi-sidebar-item-button:focus-visible {
                            background-color: rgba(255, 255, 255, 0.06) !important;
                        }

                        .fi-sidebar-item.fi-active > .fi-sidebar-item-button {
                            background-color: rgb(var(--primary-600)) !important;
                        }

                        .fi-sidebar-item.fi-active > .fi-sidebar-item-button .fi-sidebar-item-label,
                        .fi-sidebar-item.fi-active > .fi-sidebar-item-button .fi-sidebar-item-icon {
                            color: #FFFFFF !important;
                        }

                        .fi-sidebar-group-label {
                            color: rgba(148, 178, 209, 0.75) !important;
                        }

                        .fi-sidebar-group-icon {
                            color: rgba(148, 178, 209, 0.6) !important;
                        }

                        /* Tombol collapse/expand sidebar (panah di
                           .fi-sidebar-header, lihat vendor/filament/filament/
                           resources/views/components/sidebar/index.blade.php)
                           pakai <x-filament::icon-button color="gray"> --
                           class aslinya (text-gray-400) masih lumayan
                           kebaca di navy, tapi dipertegas dikit biar
                           konsisten dengan opacity token lain di atas. */
                        .fi-sidebar-header .fi-icon-btn {
                            color: rgba(226, 232, 240, 0.65) !important;
                        }

                        /* User lapor (2026-09-03) jarak antara header logo
                           & item nav pertama ("Home") kejauhan -- bawaan
                           Filament `.fi-sidebar-nav` pakai `py-8` (2rem
                           atas+bawah, lihat vendor/filament/filament/
                           resources/views/components/sidebar/index.blade.php)
                           terlepas dari tinggi header di atasnya. Cuma
                           padding ATAS yang dikecilkan (bawah tetap 2rem --
                           itu jarak nyaman sebelum scroll area berakhir,
                           bukan yang dikomplain). */
                        .fi-sidebar-nav {
                            padding-top: 1rem;
                        }

                        /* Breadcrumb "Dashboard > Halaman Ini" (2026-09-03,
                           lihat resources/views/vendor/filament-panels/
                           components/header/index.blade.php untuk kenapa
                           breadcrumb ini di-generate manual) -- crumb
                           TERAKHIR (halaman saat ini, bukan link) ditebalkan
                           & diwarnai primary supaya beda dari "Dashboard"
                           di depannya, konsisten dengan referensi
                           (screenshot "Dashboard > Users & Roles" -- crumb
                           terakhir lebih menonjol). */
                        .fi-breadcrumbs-item:last-child .fi-breadcrumbs-item-label {
                            color: rgb(var(--primary-600));
                            font-weight: 600;
                        }

                        /* UI redesign lanjutan (2026-09-02, warna diupdate
                           2026-09-03 rebrand): user lapor box logo "WMS
                           Cold Storage" di atas sidebar kelihatan beda
                           warna dari sidebar-nya sendiri -- .fi-sidebar-header
                           itu elemen TERPISAH dari .fi-sidebar (lihat
                           vendor/filament/filament/resources/views/
                           components/sidebar/index.blade.php), dengan
                           bg-white eksplisit sendiri + ring/shadow
                           pemisah, tidak otomatis ikut warna override
                           sidebar di atas. Disamakan ke warna sidebar yang
                           sama (sekarang navy, dulu krem) + border bawah
                           (ganti ring) supaya menyatu, bukan kotak
                           terpisah. */
                        .fi-sidebar-header {
                            background-color: #071C31;
                            box-shadow: none;
                            border-bottom: 1px solid rgba(255, 255, 255, 0.08);
                        }

                        html.dark .fi-sidebar-header {
                            background-color: #071C31;
                            border-bottom: 1px solid rgba(255, 255, 255, 0.08);
                        }

                        /* Brand mark ikon (2026-09-08) -- lihat komentar
                           panjang di ->brandLogo()/->brandName() di atas
                           untuk kenapa ini Htmlable generik, bukan logo
                           perusahaan. Discope ke `.fi-sidebar-header`
                           (bukan `.fi-logo` polos) -- itu satu-satunya
                           tempat komponen ini pernah render di app ini
                           (nav samping, bukan nav atas, lihat catatan di
                           topbar/index.blade.php). */
                        .fi-sidebar-header .fi-logo {
                            width: 100%;
                        }

                        /* Brand mark = logo PT Kent Coldstorage Jakarta (2026-09-28,
                           permintaan user; menggantikan brand generik ikon+teks).
                           Logo hijau tua berlatar putih di atas sidebar navy gelap
                           -> kartu putih membulat. Tinggi header default Filament
                           (h-16 = 4rem) terlalu pendek untuk logo persegi, jadi
                           dilonggarkan lewat selector berspesifisitas lebih tinggi. */
                        .fi-sidebar .fi-sidebar-header {
                            height: auto;
                            min-height: 4rem;
                            padding-block: 0.75rem;
                        }

                        .wms-brand-mark {
                            display: flex;
                            align-items: center;
                            gap: 0.75rem;
                            width: 100%;
                        }

                        .wms-brand-mark__logo-wrapper {
                            display: flex;
                            align-items: center;
                            justify-content: center;
                            width: 2.75rem;
                            height: 2.75rem;
                            padding: 0.25rem;
                            border-radius: 0.625rem;
                            background-color: #FFFFFF;
                            box-shadow: 0 1px 3px rgba(0, 0, 0, 0.25);
                            flex-shrink: 0;
                        }

                        .wms-brand-mark__img {
                            display: block;
                            width: 100%;
                            height: 100%;
                            object-fit: contain;
                        }

                        .wms-brand-mark__text {
                            display: flex;
                            flex-direction: column;
                            min-width: 0;
                            line-height: 1.25;
                        }

                        .wms-brand-mark__title {
                            font-size: 0.875rem;
                            font-weight: 700;
                            color: #F8FAFC;
                            letter-spacing: -0.01em;
                            white-space: nowrap;
                            overflow: hidden;
                            text-overflow: ellipsis;
                        }

                        .wms-brand-mark__subtitle {
                            font-size: 0.75rem;
                            font-weight: 500;
                            color: rgba(148, 178, 209, 0.85);
                            letter-spacing: 0.02em;
                        }

                        /* UI redesign — topbar (2026-09-02, warna diupdate
                           2026-09-03 rebrand): bar default Filament (ring-1
                           ring-gray-950/5 shadow-sm) kelihatan flat/
                           menempel rata dengan konten di bawahnya -- kasih
                           depth (shadow lembut) & garis pemisah senada
                           navy sidebar di atas (dulu senada krem/hangat),
                           supaya kelihatan sebagai elemen terpisah, bukan
                           menyatu ke halaman. */
                        .fi-topbar > nav {
                            border-bottom: 1px solid rgba(7, 28, 49, 0.08);
                            box-shadow: 0 4px 16px -8px rgba(7, 28, 49, 0.12);
                        }

                        html.dark .fi-topbar > nav {
                            border-bottom: 1px solid rgba(255, 255, 255, 0.06);
                            box-shadow: 0 4px 16px -8px rgba(0, 0, 0, 0.4);
                        }

                        /* Topbar -- judul halaman + jam berjalan (2026-09-03,
                           lihat resources/views/vendor/filament-panels/
                           components/topbar/index.blade.php untuk markup-nya).
                           Dua blok teks polos (bukan komponen Filament),
                           jadi warnanya HARUS di-set eksplisit di sini --
                           tidak ada default bawaan yang bisa ditumpangi. */
                        .wms-topbar-heading__title {
                            margin: 0;
                            font-size: 0.9375rem;
                            font-weight: 700;
                            color: #0F172A;
                            line-height: 1.3;
                        }

                        .wms-topbar-heading__subtitle {
                            margin: 0;
                            font-size: 0.75rem;
                            color: #64748B;
                            line-height: 1.3;
                        }

                        .wms-topbar-clock {
                            text-align: right;
                            padding-inline-start: 1rem;
                            border-inline-start: 1px solid rgb(var(--gray-200));
                        }

                        .wms-topbar-clock__time {
                            margin: 0;
                            font-size: 0.875rem;
                            font-weight: 600;
                            color: #0F172A;
                            line-height: 1.3;
                            font-variant-numeric: tabular-nums;
                        }

                        .wms-topbar-clock__date {
                            margin: 0;
                            font-size: 0.75rem;
                            color: #64748B;
                            line-height: 1.3;
                        }

                        /* User menu trigger -- avatar + nama + role (2026-09-03,
                           lihat resources/views/vendor/filament-panels/
                           components/user-menu.blade.php). Trigger asli
                           Filament cuma <button> polos berisi avatar,
                           tanpa styling layout apa pun (tidak perlu
                           override) -- semua class di bawah class BARU
                           milik kita sendiri. */
                        .wms-user-menu-trigger {
                            display: flex;
                            align-items: center;
                            gap: 0.625rem;
                            padding: 0.25rem 0.375rem;
                            border-radius: 0.5rem;
                            transition: background-color 75ms;
                        }

                        .wms-user-menu-trigger:hover {
                            background-color: rgb(var(--gray-100));
                        }

                        .wms-user-menu-trigger__text {
                            display: flex;
                            flex-direction: column;
                            align-items: flex-start;
                            line-height: 1.3;
                        }

                        .wms-user-menu-trigger__name {
                            font-size: 0.8125rem;
                            font-weight: 600;
                            color: #0F172A;
                        }

                        .wms-user-menu-trigger__role {
                            font-size: 0.75rem;
                            color: #64748B;
                        }

                        .wms-user-menu-trigger__chevron {
                            width: 1rem;
                            height: 1rem;
                            color: #94A3B8;
                            flex-shrink: 0;
                        }

                        @media (max-width: 767px) {
                            .wms-user-menu-trigger__text {
                                display: none;
                            }
                        }

                        /* Stat card hover elevation (2026-09-03, "home
                           dibagusin lagi" -- lihat resources/views/vendor/
                           filament-widgets/stats-overview-widget/stat.blade.php
                           untuk badge ikon berwarna & garis aksen). Class
                           Tailwind yang tadinya mau dipakai (`shadow-md`,
                           `transition-shadow`, `hover:shadow-md`) TERNYATA
                           tidak ada di compiled CSS Filament (dicek dulu,
                           bukan diasumsikan aman -- pola yang sama dengan
                           bug invisible-color yang sudah didokumentasikan
                           panjang lebar di file ini) -- dibuat CSS polos
                           sendiri sebagai gantinya. */
                        .wms-stat {
                            transition: box-shadow 150ms ease, transform 150ms ease;
                        }

                        .wms-stat:hover {
                            box-shadow: 0 8px 20px -6px rgba(7, 28, 49, 0.16);
                            transform: translateY(-1px);
                        }

                        @media (prefers-reduced-motion: reduce) {
                            .wms-stat {
                                transition: none;
                            }

                            .wms-stat:hover {
                                transform: none;
                            }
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

                        /* Bug ditemukan & diperbaiki (2026-09-08, UI
                           redesign Laporan Jatuh Tempo Periode): varian
                           "underline saat hover" (link Cage ID di tabel)
                           TIDAK ADA di compiled CSS -- dicek literal,
                           nol match, sama pola persis seperti
                           `hover:ring-primary-500` di atas. Bare
                           `underline` (tanpa varian hover) MEMANG ada,
                           tapi itu bikin link selalu bergaris bawah,
                           bukan cuma saat hover. Class polos (bukan
                           sintaks Tailwind hover-colon) supaya reusable
                           di halaman lain yang butuh pola sama. */
                        .wms-hover-underline:hover {
                            text-decoration: underline;
                        }

                        /* Bug ditemukan & diperbaiki (2026-09-08, audit
                           sistematis seluruh halaman app -- bukan cuma
                           satu halaman yang dilaporkan user, tapi sweep
                           penuh semua file blade custom): barcode-scan-input.blade.php
                           (opsi kamera/galeri, tombol ganti kamera/tutup
                           kamera) pakai varian hover/disabled yang rupanya
                           SUDAH RUSAK dari awal DUA cara sekaligus -- (1)
                           varian hover-colon/disabled-colon-nya sendiri
                           tidak ada di compiled CSS (sama pola seperti
                           semua bug lain di sini), DAN (2) di beberapa
                           tempat malah nyambung tanpa spasi dengan sisa
                           class dark-mode lama yang harusnya sudah
                           dihapus total sejak ->darkMode(false) (mis.
                           "hover:text-gray-700:text-gray-200" -- satu
                           token tidak valid, bukan dua class terpisah).
                           Class polos di bawah ini gantinya. */
                        /* 'gray' di app ini di-set ke Slate (lihat ->colors()
                           di atas), bukan gray Tailwind default -- pakai
                           CSS variable --gray-*, bukan RGB hardcode,
                           supaya konsisten kalau palet gray-nya diganti
                           lagi nanti. */
                        .wms-hover-text-gray-700:hover {
                            color: rgb(var(--gray-700));
                        }

                        .wms-hover-bg-gray-200:hover {
                            background-color: rgb(var(--gray-200));
                        }

                        .wms-disabled-opacity-60:disabled {
                            opacity: 0.6;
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

                        /* Bug ditemukan & diperbaiki (2026-09-08, laporan
                           user: kartu Laporan Okupansi bertumpuk satu
                           kolom penuh alih-alih sejajar): widget
                           attention-widget.blade.php (dashboard Home)
                           pakai `grid-cols-1 gap-6 lg:grid-cols-3` --
                           `lg:grid-cols-3` TIDAK ADA di compiled CSS
                           (dicek literal, nol match, sama akar masalah
                           persis seperti bug Laporan Okupansi di atas)
                           -- 3 kolom kontennya TIDAK PERNAH sejajar di
                           layar lebar, selalu bertumpuk 1 kolom. Beda
                           dari kartu stat Laporan Okupansi (jumlahnya
                           bisa berubah, auto-fit lebih cocok), 3 seksi di
                           sini TETAP 3 -- butuh breakpoint media query
                           sungguhan (bukan bisa lewat inline style
                           attribute polos), jadi ditaruh di sini sebagai
                           class bersama, bukan Tailwind utility yang bisa
                           ada/tidak ada tanpa diketahui.

                           PENTING: JANGAN kutip judul/teks widget yang
                           punya guard akses role (mis. heading widget
                           back-office) literal di komentar manapun DI
                           SINI -- `<style>` HEAD_END ini dirender ke
                           SETIAP halaman panel apa pun rolenya (bukan
                           cuma saat widget-nya sendiri lolos guard
                           akses), jadi teks apa pun yang ditulis literal
                           di sini otomatis "bocor" ke HTML forklift/gate
                           juga. Ketauan dari ComprehensiveRoleAccessTest
                           gagal (assertDontSee widget heading) begitu
                           versi awal komentar ini pernah menyebutnya
                           literal. */
                        .wms-attention-grid {
                            display: grid;
                            grid-template-columns: 1fr;
                            gap: 1.5rem;
                        }

                        @media (min-width: 1024px) {
                            .wms-attention-grid {
                                grid-template-columns: repeat(2, minmax(0, 1fr));
                            }
                        }

                        /* Review 3 P3 (2026-09-08): reviewer eksternal ukur
                           langsung di Outbound Order -- tabel butuh 1424px,
                           area konten cuma 1150px, tombol Pick List/Cetak
                           Surat Jalan/Ubah/Hapus jatuh 242px di luar tepi
                           kanan jendela, TANPA scrollbar terlihat atau
                           bayangan/tanda apa pun bahwa tabel masih
                           berlanjut ke kanan -- user harus MENEBAK untuk
                           geser tabel. Sama di Daftar Cage (Lihat/Cetak
                           Label tersembunyi).

                           Filament v3 TIDAK punya opsi "sticky actions
                           column" bawaan (dicek ke source
                           vendor/filament/tables) -- kolom aksi cuma <td
                           class="fi-ta-actions-cell"> polos, ikut discroll
                           horizontal bareng kolom lain. Global (BUKAN per
                           resource) supaya SEMUA tabel lebar di app ini
                           (Inbound Order, Invoice, User, dst -- bukan cuma
                           2 yang diukur reviewer) otomatis ikut terlindungi
                           tanpa perlu diulang manual satu-satu.

                           `position: sticky; right: 0` -- container tabel
                           (`.fi-ta-content`) sudah overflow-x-auto bawaan
                           Filament (dicek langsung), jadi sticky nempel ke
                           tepi kanan VIEWPORT SCROLL yang terlihat, bukan ke
                           tepi tabel yang sesungguhnya. Background solid
                           WAJIB (tanpa itu, kolom sticky "tembus pandang" --
                           konten kolom lain yang discroll akan terlihat
                           menimpa lewat baground transparan) -- putih dicek
                           SAMA PERSIS dengan bg-white baris tabel default
                           Filament (vendor/filament/tables/.../index.blade.php,
                           class fi-ta-record). `tr:hover .fi-ta-actions-cell`
                           (bukan duplikasi logic hover Tailwind manapun --
                           ini native CSS :hover pseudo-class di elemen
                           <tr> yang sama, otomatis nyala BARENGAN dengan
                           kapan pun Tailwind hover:bg-gray-50 milik
                           Filament sendiri nyala) supaya warna kolom sticky
                           tetap konsisten dengan baris saat di-hover, tidak
                           terlihat "terpotong" beda warna dari sisa baris.

                           box-shadow di sisi KIRI kolom sticky -- ini bagian
                           dari fix-nya, bukan cuma kosmetik: PERSIS tanda
                           visual yang reviewer bilang tidak ada sama sekali
                           ("tidak ada... bayangan/tanda bahwa tabel masih
                           berlanjut ke kanan") -- begitu ada baris yang
                           discroll (konten di baliknya bergerak), bayangan
                           ini jadi sinyal "ada konten lain di balik sini"
                           tanpa perlu scrollbar terlihat sama sekali. */
                        .fi-ta-actions-cell {
                            position: sticky;
                            right: 0;
                            z-index: 4;
                            background-color: #fff;
                            box-shadow: -8px 0 8px -8px rgba(0, 0, 0, 0.15);
                        }

                        tr:hover .fi-ta-actions-cell {
                            background-color: rgb(var(--gray-50));
                        }

                        .fi-ta-actions-header-cell {
                            position: sticky;
                            right: 0;
                            z-index: 4;
                            background-color: rgb(var(--gray-50));
                        }
                    </style>
                    HTML,
            )
            // Urutan grup sidebar dikunci eksplisit di sini (2026-09-08) --
            // sebelumnya cuma ikut urutan penemuan file discoverPages()/
            // discoverResources() yang implisit & rapuh, tidak pernah
            // diatur eksplisit. `$navigationGroup` string di tiap
            // Page/Resource (mis. 'Inbound', 'Pengaturan') TIDAK berubah --
            // cuma urutan RENDER grup-nya yang dikunci di sini, supaya
            // tidak bisa geser lagi tanpa sengaja kalau ada file baru
            // ditambahkan nanti. Sempat dicoba taruh "Pengaturan" antara
            // Invoicing & Master Data (percobaan pertama, salah tafsir
            // permintaan user) -- dikoreksi lagi ke urutan final yang
            // user maksud: Pengaturan paling AKHIR, setelah Master Data.
            // Urutan ini dikunci di
            // SidebarStructureTest::test_navigation_groups_render_in_this_exact_order().
            ->navigationGroups([
                NavigationGroup::make('Inbound'),
                NavigationGroup::make('Outbound'),
                NavigationGroup::make('Laporan'),
                NavigationGroup::make('Invoicing'),
                NavigationGroup::make('Master Data'),
                NavigationGroup::make('Pengaturan'),
            ])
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
