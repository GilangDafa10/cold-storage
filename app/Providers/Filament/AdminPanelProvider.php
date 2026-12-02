<?php

namespace App\Providers\Filament;

use App\Filament\Pages\Auth\Login;
use App\Filament\Pages\OutboundCepat;
use App\Filament\Resources\InboundOrderResource\Pages\CreateInboundOrder;
use App\Filament\Resources\InboundOrderResource\Pages\EditInboundOrder;
use App\Http\Middleware\EnsurePdaDevice;
use App\Http\Middleware\RedirectRecordPagesToDrawers;
use App\Http\Middleware\RolePortalEntry;
use App\Http\Middleware\TrackUserActivity;
use App\Livewire\ScanWeighing;
use App\UserRole;
use Filament\Actions\MountableAction;
use Filament\Enums\ThemeMode;
use Filament\FontProviders\LocalFontProvider;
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
use Filament\Tables\Columns\TextColumn;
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
        TextColumn::configureUsing(fn (TextColumn $column) => $column->placeholder('-'));

        // One dismiss control: keep X, or retain Cancel if an action hides X.
        MountableAction::configureUsing(function ($modal): void {
            $modal->modalCancelAction(fn ($action) => $modal->hasModalCloseButton() ? false : $action);
        });
        ExportAction::configureUsing(fn (ExportAction $action) => $action->stickyModalFooter());
        ImportAction::configureUsing(fn (ImportAction $action) => $action->stickyModalFooter());
    }

    public function panel(Panel $panel): Panel
    {
        return $panel
            ->default()
            ->id('admin')
            ->breadcrumbs(false)
            ->spa()
            ->spaUrlExceptions(fn (): array => [url('cold-storage/cage-assets/*/label*'), url('cold-storage/outbound-orders/*/delivery-note')])
            ->globalSearchKeyBindings(['command+k', 'ctrl+k'])
            ->globalSearchFieldSuffix(fn (): string => str_contains(request()->userAgent() ?? '', 'Macintosh') ? '⌘ K' : 'Ctrl K')
            ->renderHook(PanelsRenderHook::BODY_END, fn () => view('filament.partials.session-recovery'))
            ->renderHook(PanelsRenderHook::BODY_END, fn () => Blade::render('@auth @livewire(\'record-drawer\') @endauth'))
            ->renderHook(PanelsRenderHook::BODY_END, fn () => ! request()->routeIs(OutboundCepat::getRouteName()) && ScanWeighing::canAccess()
                ? Blade::render("@livewire('scan-weighing')")
                : '')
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
            ->homeUrl(fn () => auth()->user()?->role?->landingUrl())
            // Approved Silverline prototype: retain native Filament behavior with Kent colors.
            ->colors([
                'primary' => Color::hex('#07513D'),
                'success' => Color::hex('#236746'),
                'warning' => Color::hex('#7D591A'),
                'danger' => Color::hex('#A83C3C'),
                'info' => Color::hex('#315E7A'),
                'gray' => Color::Slate,
            ])
            // Preserve PT Kent branding; shell styling is in resources/css/wms/shell.css.
            ->brandName('PT Kent Coldstorage Jakarta')
            ->brandLogo(fn () => new HtmlString(view('filament.brand-mark')->render()))
            ->brandLogoHeight('auto')
            ->font('Inter', provider: LocalFontProvider::class)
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
            // Native collapsible sidebar keeps navigation state and role filtering in Filament.
            ->sidebarWidth('13rem')
            ->collapsedSidebarWidth('7.5rem')
            ->sidebarCollapsibleOnDesktop()
            // Start with a closed drawer/compact rail only when there is no saved preference.
            ->renderHook(
                PanelsRenderHook::HEAD_START,
                fn (): string => <<<'HTML'
                    <script>
                        (function () {
                            try {
                                if (localStorage.getItem('isOpen') === null) {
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
                PanelsRenderHook::PAGE_HEADER_WIDGETS_AFTER,
                fn (): string => Blade::render('<x-inbound-tabs active="orders" />'),
                scopes: [
                    EditInboundOrder::class,
                    CreateInboundOrder::class,
                ],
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
            ->renderHook(PanelsRenderHook::PAGE_HEADER_WIDGETS_AFTER, fn (array $scopes) => view('filament.partials.module-navigation', ['scopes' => $scopes]))
            ->renderHook(PanelsRenderHook::HEAD_END, fn () => view('filament.partials.admin-shell-theme'))
            ->navigationGroups([
                NavigationGroup::make('Inbound')->icon('heroicon-o-inbox-arrow-down'),
                NavigationGroup::make('Warehouse')->icon('heroicon-o-building-storefront'),
                NavigationGroup::make('Outbound')->icon('heroicon-o-truck'),
                NavigationGroup::make('Outbound Cepat')->icon('heroicon-o-scale'),
                NavigationGroup::make('Laporan')->icon('heroicon-o-chart-bar-square'),
                NavigationGroup::make('Invoicing')->icon('heroicon-o-document-currency-dollar'),
                NavigationGroup::make('Master Data')->icon('heroicon-o-squares-2x2'),
                NavigationGroup::make('Log Aktivitas')->icon('heroicon-o-clock'),
                NavigationGroup::make('Pengaturan')->icon('heroicon-o-cog-6-tooth'),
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
            // Gate uses a responsive monitoring shell; avoid resuming a hidden
            // lazy notification placeholder twice when the viewport changes.
            ->databaseNotifications(isLazy: fn (): bool => auth()->user()?->role !== UserRole::GATE_SECURITY)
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
                RolePortalEntry::class,
                VerifyCsrfToken::class,
                SubstituteBindings::class,
                DisableBladeIconComponents::class,
                DispatchServingFilamentEvent::class,
            ])
            ->authMiddleware([
                Authenticate::class,
                RedirectRecordPagesToDrawers::class,
            ])
            ->authMiddleware([TrackUserActivity::class, EnsurePdaDevice::class], isPersistent: true);
    }
}
