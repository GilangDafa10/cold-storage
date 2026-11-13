<?php

namespace App\Http\Middleware;

use App\Services\PdaDeviceService;
use App\UserRole;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;

class EnsurePdaDevice
{
    /**
     * Handle an incoming request.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->user()?->role !== UserRole::FORKLIFT_DRIVER || $request->routeIs('filament.*.auth.logout')) {
            return $next($request);
        }
        $service = app(PdaDeviceService::class);

        try {
            return $service->run($request->user(), $service->sessionDevice(), fn () => $next($request));
        } catch (ValidationException $error) {
            abort(403, collect($error->errors())->flatten()->first());
        }
    }
}
