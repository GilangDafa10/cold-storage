<?php

namespace App\Providers;

use App\Http\Middleware\EnsurePdaDevice;
use App\Http\Responses\Auth\LogoutResponse;
use App\Models\Setting;
use App\Session\PdaDatabaseSessionHandler;
use App\Tables\KentTable;
use Filament\Infolists\Infolist;
use Filament\Tables\Table;
use Illuminate\Session\SessionManager;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\ServiceProvider;
use Livewire\Features\SupportFileUploads\FilePreviewController;
use Livewire\Features\SupportFileUploads\FileUploadController;
use Livewire\Livewire;
use Livewire\Mechanisms\FrontendAssets\FrontendAssets;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->bind(\Filament\Http\Responses\Auth\Contracts\LogoutResponse::class, LogoutResponse::class);
        $this->app->bind(Table::class, KentTable::class);

        $this->app->afterResolving('session', function (SessionManager $manager) {
            $manager->extend('database', fn ($app) => new PdaDatabaseSessionHandler(
                $app['db']->connection(config('session.connection')),
                config('session.table'),
                (int) config('session.standard_lifetime', config('session.lifetime')),
                $app,
            ));
        });

        // Filament's own export/import download routes (filament.exports.download,
        // filament.imports.failed-rows.download -- see
        // vendor/filament/actions/routes/web.php) are registered by
        // Filament\Actions\ActionsServiceProvider as a global package route
        // under a bare "filament" prefix, completely outside the Panel's own
        // path("cold-storage/admin") group. Nothing auto-prepends our URL
        // subpath to them, so route('filament.exports.download', ...) (called
        // from vendor code, e.g. ExportFormat::getDownloadNotificationAction())
        // generated a plain /filament/exports/{id}/download link -- 404 in
        // production, since nginx only forwards /cold-storage/* to this app.
        // Found live (test-dev-a.md #12, layer 4) by actually clicking the
        // "Download .xlsx" notification action, not just checking the job
        // succeeded in the DB.
        //
        // Filament exposes exactly this knob for subpath deployments:
        // 'system_route_prefix' (default 'filament') is read directly -- not
        // lazily -- when that package's routes are registered, so it MUST be
        // set here in register(), before any provider's boot() runs (Laravel
        // finishes register() on every provider before booting any of them).
        // Setting it in boot() would be too late, same class of ordering
        // hazard already noted below for Livewire's setScriptRoute().
        $basePath = $this->urlSubpath();

        if ($basePath !== '') {
            config(['filament.system_route_prefix' => $basePath.'/filament']);
        }
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Livewire::addPersistentMiddleware([EnsurePdaDevice::class]);
        // The app is reverse-proxied under a URL subpath (e.g. /cold-storage)
        // and nginx forwards the full, unstripped path through to this app, so
        // every route (including Filament's panel path) is registered with the
        // subpath baked in. Normal route()/url()/asset() calls then resolve
        // correctly on their own from the request's own host + route pattern.
        //
        // Livewire is the one exception: it builds its own asset/update URLs as
        // root-relative paths, bypassing route-based generation entirely, so it
        // needs the subpath spelled out explicitly here.
        $basePath = $this->urlSubpath();

        if ($basePath !== '') {
            config(['livewire.asset_url' => $basePath.(config('app.debug') ? '/livewire/livewire.js' : '/livewire/livewire.min.js')]);

            Livewire::setUpdateRoute(fn ($handle) => Route::post($basePath.'/livewire/update', $handle)->middleware('web'));

            // setScriptRoute() only sticks if it runs after Livewire's own
            // provider boot (order isn't guaranteed), so register the actual
            // file-serving route directly instead of relying on it.
            Route::get($basePath.'/livewire/livewire.js', [FrontendAssets::class, 'returnJavaScriptAsFile']);
            Route::get($basePath.'/livewire/livewire.min.js', [FrontendAssets::class, 'returnJavaScriptAsFile']);

            // Review 2 O11 (2026-09-07): Fase 0 sudah menandai risiko ini
            // ("kalau nanti pakai fitur Livewire file upload/preview...
            // route itu BELUM di-override untuk subpath -- akan 404
            // sampai ditambahkan serupa") -- ini yang menyelesaikannya,
            // dipicu oleh field Upload Logo yang baru dibuat (Pengaturan.php).
            // SupportFileUploads::provide() (vendor) mendaftarkan
            // '/livewire/upload-file' & '/livewire/preview-file/{filename}'
            // root-relative, sama seperti livewire/update sebelum
            // di-override di atas -- TIDAK ada hook resmi seperti
            // setUpdateRoute()/setScriptRoute() untuk fitur ini (dicek ke
            // LivewireManager, cuma dua itu yang ada).
            //
            // Percobaan pertama (deploy 2026-09-07 09:42 WIB, PR #68) daftar
            // ulang route BARU dengan nama SAMA PERSIS (Route::post(...)->
            // name('livewire.upload-file')) -- jalan normal tanpa cache
            // (nameList di RouteCollection ditimpa terlepas urutan), TAPI
            // dua objek Route bernama sama tetap ada di collection, dan
            // `php artisan route:cache` menolaknya saat serialize:
            // "Unable to prepare route [...] for serialization. Another
            // route has already been assigned name [livewire.upload-file]."
            // -- production deploy gagal.
            //
            // Percobaan kedua (PR #69) ganti jadi menimpa URI route yang
            // SUDAH didaftarkan Livewire di tempat (Route::setUri()) --
            // BENAR kalau LivewireServiceProvider::boot() jalan DULUAN.
            // Asumsi itu SALAH: deploy berikutnya (2026-09-07 10:11 WIB,
            // run 34110169689) gagal lagi dengan error PERSIS SAMA. Provider
            // APLIKASI ini ternyata boot LEBIH DULU dari provider PACKAGE
            // Livewire -- urutan register provider TIDAK dijamin Laravel ke
            // arah manapun -- jadi getByName() di sini tidak nemu apa-apa,
            // jatuh ke fallback (daftar route baru), lalu Livewire
            // mendaftarkan route-nya sendiri setelahnya -- dobel lagi.
            //
            // Fix yang benar: JANGAN bergantung urutan provider sama sekali.
            // $this->app->booted() cuma jalan SEKALI, dijamin SETELAH semua
            // provider -- punya sendiri maupun package manapun -- selesai
            // boot() (lihat Illuminate\Foundation\Application::boot():
            // bootedCallbacks baru di-fire setelah loop bootProvider selesai
            // total). Jadi route Livewire dijamin sudah ada saat closure ini
            // jalan, urutan provider apa pun tidak relevan lagi.
            $this->app->booted(function () use ($basePath) {
                $this->retargetLivewireFileRoute('livewire.upload-file', $basePath.'/livewire/upload-file', 'post', FileUploadController::class);
                $this->retargetLivewireFileRoute('livewire.preview-file', $basePath.'/livewire/preview-file/{filename}', 'get', FilePreviewController::class);
            });
        }

        $this->applySettingsOverridesToPrintConfig();

        $this->forceConsistentDecimalFormatting();
    }

    /**
     * Review 3 S3 (2026-09-08): reviewer eksternal ketemu pemisah desimal
     * tidak konsisten di seluruh app -- Berat Bersih di Movement Log
     * tampil "195,5" (koma), sementara PDF/widget lain untuk angka kg yang
     * SAMA persis selalu tampil "195.50" (titik).
     *
     * Root cause (ditelusuri sampai ke source Filament, bukan tebakan):
     * SEMUA TextColumn/TextEntry di app ini yang dipanggil ->numeric() TANPA
     * argumen decimalSeparator/thousandsSeparator eksplisit jatuh ke
     * `Illuminate\Support\Number::format()`, yang defaultnya locale-aware
     * lewat `Table::$defaultNumberLocale ?? config('app.locale')` (lihat
     * vendor/filament/tables/src/Columns/Concerns/CanFormatState.php).
     * .env APP_LOCALE=id -> id_ID pakai koma sebagai pemisah desimal (CLDR),
     * jadi SETIAP kolom kg yang cuma ->numeric() polos otomatis koma --
     * padahal SEMUA nilai Rupiah di app ini (Invoice, Rate Card, Laporan
     * Piutang) SUDAH konsisten pakai number_format($x, 0, ',', '.') mentah
     * di formatStateUsing() sendiri (tidak lewat jalur locale ini sama
     * sekali, jadi TIDAK terpengaruh perubahan ini), dan semua PDF/widget
     * kg lain (label-cage, tanda-terima, surat-jalan, StockByCustomerWidget,
     * dst) sudah konsisten pakai number_format($x, 2) mentah (selalu titik,
     * PHP tidak locale-aware secara default) -- jalur ->numeric() Filament
     * inilah SATU-SATUNYA yang menyimpang dari konvensi yang sudah dominan
     * di seluruh app.
     *
     * Fix: satu titik kontrol global (bukan diulang manual di tiap kolom)
     * -- override default locale KHUSUS untuk jalur formatting Filament ini
     * ke 'en' (titik desimal, koma ribuan -- PERSIS sama dengan default
     * number_format() PHP tanpa argumen, yang notabene sudah dipakai
     * dominan di app ini). Sengaja BUKAN ubah config('app.locale') itu
     * sendiri -- itu juga dipakai Carbon/tanggal & terjemahan lain yang
     * TIDAK bermasalah, cuma jalur number formatting Filament yang perlu
     * diselaraskan.
     *
     * Ini TIDAK menyentuh kolom `->numeric()` yang cuma untuk hitungan
     * bulat (jumlah dus, jumlah cage, dst) -- locale 'en' vs 'id' sama-sama
     * tidak menampilkan desimal untuk nilai tanpa pecahan, cuma pemisah
     * ribuan yang beda (koma vs titik) -- dan app ini belum pernah
     * menampilkan angka >= 1.000 di kolom-kolom itu, jadi tidak ada regresi
     * yang teramati.
     *
     * TIDAK termasuk cakupan fix ini: `<input type="number">` HTML5 native
     * (mis. Berat Kotor di Penimbangan) memang bisa tampil pakai koma di
     * browser dengan locale OS/browser Indonesia -- ini perilaku BROWSER
     * (bukan kode app ini) sesuai spesifikasi HTML5, dan `value` yang
     * SUNGGUHAN dikirim/disimpan ke server tetap SELALU pakai titik apa
     * pun yang ditampilkan di kotaknya. Mengubah ini butuh ganti total dari
     * `type="number"` (dengan spinner & validasi native browser) ke
     * `type="text"` + masking JS custom -- perubahan UX yang jauh lebih
     * besar dari cakupan temuan "Kecil" ini, tidak dilakukan di sini.
     */
    private function forceConsistentDecimalFormatting(): void
    {
        Table::$defaultNumberLocale = 'en';
        Infolist::$defaultNumberLocale = 'en';
    }

    /**
     * Review #1 T-5 (2026-08-31): config/print.php sendiri sudah menandai
     * "kalau nanti dibuatkan layar setting, tinggal baca dari DB lalu
     * fallback ke sini" -- ini implementasinya. Override config('print.*')
     * SEKALI di sini (bukan di tiap file yang baca config('print.*') satu-
     * satu) supaya SEMUA PDF (Label Cage/Tanda Terima milik A, Surat
     * Jalan/Invoice milik B) otomatis ikut terupdate tanpa menyentuh
     * file masing-masing. Cuma override field yang sungguhan diisi admin
     * (non-blank) -- field kosong tetap fallback ke .env/default lama.
     *
     * Dibungkus try/catch + Schema::hasTable() guard: kode ini jalan di
     * SETIAP request/command (termasuk sebelum migration `settings` pernah
     * dijalankan, mis. fresh install atau `php artisan migrate` itu
     * sendiri) -- tidak boleh bikin seluruh aplikasi crash cuma karena
     * tabel ini belum/tidak ada.
     */
    private function applySettingsOverridesToPrintConfig(): void
    {
        try {
            $setting = Setting::forPrintConfig();

            if (! $setting) {
                return;
            }

            // Review 2 O11 (2026-09-07): company_logo_path sekarang path
            // RELATIF terhadap disk 'public' (hasil FileUpload, lihat
            // Pengaturan.php) -- portable lintas environment, TAPI dompdf
            // (pdf.layout/label-cage, <img src="{{ config('print.company.logo_path') }}">)
            // butuh path ABSOLUT untuk baca file langsung dari disk, bukan
            // URL web. Diresolve ke absolut DI SINI (baca ulang tiap
            // request, bukan disimpan absolut ke DB) -- kalau path lama
            // dari .env (PRINT_COMPANY_LOGO) sudah absolut duluan, itu
            // tetap dipakai apa adanya (fallback config/print.php, tidak
            // pernah lewat baris ini karena $setting->company_logo_path
            // kosong).
            $logoPath = $setting->company_logo_path
                ? Storage::disk('public')->path($setting->company_logo_path)
                : null;

            $overrides = array_filter([
                'print.company.name' => $setting->company_name,
                'print.company.address' => $setting->company_address,
                'print.company.phone' => $setting->company_phone,
                'print.company.logo_path' => $logoPath,
                'print.margin.top' => $setting->margin_top_mm,
                'print.margin.right' => $setting->margin_right_mm,
                'print.margin.bottom' => $setting->margin_bottom_mm,
                'print.margin.left' => $setting->margin_left_mm,
            ], fn ($value) => filled($value));

            if ($overrides !== []) {
                config($overrides);
            }
        } catch (\Throwable $e) {
            // DB belum bisa diakses (mis. artisan command sebelum .env
            // lengkap) -- diam-diam fallback ke config/print.php statis,
            // bukan alasan seluruh aplikasi 500.
        }
    }

    /**
     * Rewrite the URI of an already-registered named route in place, instead
     * of registering a second Route object under the same name -- see the
     * long comment in boot() for why (route:cache duplicate-name crash).
     * Falls back to a fresh registration only if the vendor package ever
     * stops pre-registering the route under this name.
     */
    private function retargetLivewireFileRoute(string $name, string $uri, string $method, string $controller): void
    {
        // BUKAN Route::getRoutes()->getByName() -- itu baca dari nameList,
        // sebuah index TERPISAH dari daftar route yang cuma keisi saat
        // add() dipanggil (Route::post(...) dibungkus di sini), SEBELUM
        // ->name(...) sempat dipanggil di baris yang sama (chaining method
        // pada objek yang SAMA, tapi add() ke koleksi sudah kejadian lebih
        // dulu) -- artinya getByName() SELALU null untuk route manapun yang
        // didaftarkan lewat pola chaining standar ini, sampai ada yang
        // eksplisit manggil refreshNameLookups() (Laravel sendiri baru
        // melakukan itu lewat booted() callback punya
        // Illuminate\Foundation\Support\Providers\RouteServiceProvider --
        // urutan booted() callback KITA vs PUNYA LARAVEL itu FIFO
        // berdasarkan urutan register, TIDAK dijamin punya Laravel duluan).
        // Dibuktikan langsung: percobaan kedua (PR #69, pakai getByName())
        // gagal identik di production meski sudah dibungkus
        // $this->app->booted() -- getByName() tetap null padahal route
        // Livewire SUDAH fisik terdaftar di koleksi saat itu.
        //
        // Iterasi langsung baca $route->getName() dari objek Route-nya
        // sendiri -- itu properti biasa (di-set balik oleh ->name()),
        // BUKAN index terpisah yang bisa basi.
        $route = collect(Route::getRoutes())->first(fn ($r) => $r->getName() === $name);

        if ($route) {
            // setUri() (beda dari registrasi normal lewat Route::post()/
            // Router::prefix()) TIDAK trim slash di pinggir -- samakan
            // manual biar URI tersimpan identik formatnya dengan semua
            // route lain di aplikasi ini (tanpa leading slash).
            $route->setUri(trim($uri, '/'));

            return;
        }

        Route::{$method}($uri, [$controller, 'handle'])->name($name);
    }

    private function urlSubpath(): string
    {
        return rtrim((string) parse_url((string) config('app.url'), PHP_URL_PATH), '/');
    }
}
