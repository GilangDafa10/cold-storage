<?php

use App\Http\Middleware\RolePortalEntry;
use App\Http\Middleware\TrackUserActivity;
use Illuminate\Contracts\Auth\Middleware\AuthenticatesRequests;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->trustProxies(at: '*');
        $middleware->web(append: [TrackUserActivity::class]);
        $middleware->prependToPriorityList(
            before: AuthenticatesRequests::class,
            prepend: RolePortalEntry::class,
        );
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->dontFlash(['pin', 'pda_pin']);
        $exceptions->render(function (\Livewire\Exceptions\LivewireReleaseTokenMismatchException $exception, \Illuminate\Http\Request $request) {
            if (! $request->hasHeader('X-Livewire')) {
                return null;
            }

            return response()->json(['message' => 'Halaman telah diperbarui. Muat ulang sebelum melanjutkan.'], 419, [
                'X-WMS-Recovery' => 'reload',
                'Cache-Control' => 'no-store, private',
            ]);
        });
    })->create();
