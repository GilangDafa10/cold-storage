<?php

namespace App\Http\Responses\Auth;

use Filament\Http\Responses\Auth\LogoutResponse as BaseLogoutResponse;
use Illuminate\Http\RedirectResponse;
use Livewire\Features\SupportRedirects\Redirector;

class LogoutResponse extends BaseLogoutResponse
{
    public function toResponse($request): RedirectResponse|Redirector
    {
        // Keep native session invalidation and return to the departing account's portal.
        return redirect($request->attributes->get('logout_portal', route('cold-storage.login')));
    }
}
