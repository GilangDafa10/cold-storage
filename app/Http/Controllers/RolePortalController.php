<?php

namespace App\Http\Controllers;

use App\Filament\Pages\Dashboard;
use App\Filament\Pages\ScanGateOut;
use App\Models\User;
use App\UserRole;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;

class RolePortalController extends Controller
{
    public static function role(string $portal): UserRole
    {
        return collect(UserRole::cases())->first(fn (UserRole $role) => $role->portalSlug() === $portal)
            ?? abort(404);
    }

    public static function destination(UserRole $role): string
    {
        return match ($role) {
            UserRole::FORKLIFT_DRIVER => $role->portalUrl(),
            UserRole::GATE_SECURITY => ScanGateOut::getUrl(panel: 'admin'),
            default => Dashboard::getUrl(panel: 'admin'),
        };
    }

    public function show(Request $request, string $portal)
    {
        $role = self::role($portal);
        if ($request->user()?->is_active && $request->user()->role === $role) {
            if ($role === UserRole::FORKLIFT_DRIVER) {
                // Only the generic shell is cacheable. Private data comes from the authenticated API.
                return response()->view('pda.workspace-forklift')
                    ->header('Cache-Control', 'no-cache')->header('X-PDA-Shell', 'forklift');
            }

            return redirect(self::destination($role));
        }

        return response()->view('auth.role-portal', ['role' => $role, 'currentUser' => $request->user()])
            ->header('Cache-Control', 'no-store');
    }

    public function authenticate(Request $request, string $portal)
    {
        $role = self::role($portal);
        if ($request->user()) {
            if ($request->user()->role === $role) {
                return redirect($role->portalUrl());
            }
            throw ValidationException::withMessages(['username' => 'Keluar dari akun aktif melalui tombol ganti akun terlebih dahulu.']);
        }

        $field = $role->usesPin() ? 'pin' : 'password';
        $data = $request->validate([
            'username' => 'required|string|max:255',
            $field => $role->usesPin() ? 'required|regex:/^[0-9]{6}$/' : 'required|string',
        ]);
        $username = mb_strtolower(trim($data['username']));
        $key = 'portal-login:'.hash('sha256', $portal.'|'.$username.'|'.$request->ip());
        if (RateLimiter::tooManyAttempts($key, 5)) {
            throw ValidationException::withMessages([$field => 'Terlalu banyak percobaan. Tunggu satu menit lalu coba kembali.']);
        }
        RateLimiter::hit($key, 60);
        $user = User::whereRaw('lower(username) = ?', [$username])->where('role', $role)->where('is_active', true)->first();
        $hash = $role->usesPin() ? $user?->pda_pin : $user?->password;
        if (! $hash || ! Hash::check($data[$field], $hash)) {
            throw ValidationException::withMessages([$field => 'Username atau '.($role->usesPin() ? 'PIN' : 'password').' tidak sesuai untuk '.$role->label().'.']);
        }

        Auth::guard('web')->login($user);
        $request->session()->regenerate(true);
        $request->session()->forget('url.intended');
        $request->session()->put('auth.portal', $portal);
        RateLimiter::clear($key);

        return redirect($role->portalUrl());
    }

    public function switchAccount(Request $request, string $portal)
    {
        $role = self::role($portal);
        if ($request->user()?->role === UserRole::FORKLIFT_DRIVER) {
            // The PDA checks local events/open forms and server claims before ending its session.
            throw ValidationException::withMessages(['username' => 'Buka halaman Forklift dan gunakan Ganti Operator agar tugas serta antrean tetap aman.']);
        }
        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect($role->portalUrl());
    }
}
