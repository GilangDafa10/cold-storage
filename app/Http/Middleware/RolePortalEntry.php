<?php

namespace App\Http\Middleware;

use App\Http\Controllers\RolePortalController;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class RolePortalEntry
{
    /**
     * Handle an incoming request.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->isMethod('GET')) {
            if ($request->is('cold-storage/admin')) {
                return app(RolePortalController::class)->show($request, 'admin');
            }
            if ($request->is('cold-storage/admin/login')) {
                $request->session()->forget('url.intended');

                return redirect($request->user()
                    ? RolePortalController::destination($request->user()->role)
                    : route('cold-storage.login'));
            }
        }

        return $next($request);
    }
}
