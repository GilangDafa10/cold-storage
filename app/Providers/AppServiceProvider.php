<?php

namespace App\Providers;

use App\Models\Setting;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\ServiceProvider;
use Livewire\Livewire;
use Livewire\Mechanisms\FrontendAssets\FrontendAssets;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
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
        }

        $this->applySettingsOverridesToPrintConfig();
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
            if (! Schema::hasTable('settings')) {
                return;
            }

            $setting = Setting::query()->first();

            if (! $setting) {
                return;
            }

            $overrides = array_filter([
                'print.company.name' => $setting->company_name,
                'print.company.address' => $setting->company_address,
                'print.company.phone' => $setting->company_phone,
                'print.company.logo_path' => $setting->company_logo_path,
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

    private function urlSubpath(): string
    {
        return rtrim((string) parse_url((string) config('app.url'), PHP_URL_PATH), '/');
    }
}
