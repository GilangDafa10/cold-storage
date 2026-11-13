<?php

namespace App\Livewire\Pda;

use App\Filament\Pages\ScanPutaway;
use App\Services\PdaDeviceService;
use App\UserRole;
use Illuminate\Contracts\View\View;

class Putaway extends ScanPutaway
{
    public function boot(): void
    {
        abort_unless(auth()->user()?->is_active && auth()->user()?->role === UserRole::FORKLIFT_DRIVER && auth()->user()->canWorkRoom(), 403);
        $service = app(PdaDeviceService::class);
        $service->run(auth()->user(), $service->sessionDevice(), fn () => null);
    }

    public function render(): View
    {
        return view('pda.menus.putaway');
    }
}
