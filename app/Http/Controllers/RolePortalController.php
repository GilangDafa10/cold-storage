<?php

namespace App\Http\Controllers;

use App\Filament\Pages\Dashboard;
use App\Filament\Pages\ScanGateOut;
use App\UserRole;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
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

        return redirect($request->user()?->is_active
            ? self::destination($request->user()->role)
            : route('cold-storage.login'));
    }

    public function authenticate(Request $request, string $portal)
    {
        self::role($portal);

        // Old bookmarks never authenticate through a second login form.
        return redirect()->route('cold-storage.login');
    }

    public function switchAccount(Request $request, string $portal)
    {
        self::role($portal);
        if ($request->user()?->role === UserRole::FORKLIFT_DRIVER) {
            // The PDA checks local events/open forms and server claims before ending its session.
            throw ValidationException::withMessages(['username' => 'Buka halaman Forklift dan gunakan Ganti Operator agar tugas serta antrean tetap aman.']);
        }
        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('cold-storage.login');
    }
}
