<?php

namespace App\Providers;

use Illuminate\Support\Facades\Route;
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
    }

    private function urlSubpath(): string
    {
        return rtrim((string) parse_url((string) config('app.url'), PHP_URL_PATH), '/');
    }
}
