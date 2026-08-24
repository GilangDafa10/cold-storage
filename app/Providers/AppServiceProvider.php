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
        //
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
        $basePath = rtrim((string) parse_url((string) config('app.url'), PHP_URL_PATH), '/');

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
}
