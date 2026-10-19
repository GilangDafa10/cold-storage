<?php

namespace App\Http\Middleware;

use App\UserRole;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

class TrackUserActivity
{
    public function handle(Request $request, Closure $next): Response
    {
        if ($user = $request->user()) {
            if (! $user->is_active) {
                Auth::guard('web')->logout();
                $request->session()->invalidate();
                $request->session()->regenerateToken();

                return $request->expectsJson()
                    ? response()->json(['status' => 'error', 'message' => 'Akun Anda nonaktif. Hubungi Supervisor.', 'data' => null], 401)
                    : redirect('/cold-storage/login')->with('status', 'Akun Anda nonaktif. Hubungi Supervisor.');
            }

            // At most one timestamp write per minute; do not change profile updated_at.
            DB::table('users')->where('id', $user->id)
                ->where(fn ($q) => $q->whereNull('last_activity_at')->orWhere('last_activity_at', '<=', now()->subMinute()))
                ->update(['last_activity_at' => now()]);
        }

        $response = $next($request);

        // Run after the response too: login authenticates inside the request.
        $standard = (int) config('session.standard_lifetime', 120);
        config(['session.lifetime' => $request->user()?->role === UserRole::FORKLIFT_DRIVER
            ? max($standard, (int) config('session.pda_lifetime', 960))
            : $standard]);

        return $response;
    }
}
