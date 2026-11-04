<?php

namespace App\Http\Responses\Auth;

use Filament\Http\Responses\Auth\LogoutResponse as BaseLogoutResponse;
use Illuminate\Http\RedirectResponse;
use Livewire\Features\SupportRedirects\Redirector;

class LogoutResponse extends BaseLogoutResponse
{
    public function toResponse($request): RedirectResponse|Redirector
    {
        return redirect()->route('cold-storage.login');
    }
}
