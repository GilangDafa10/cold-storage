<?php

namespace App\Livewire\Pda;

use App\Filament\Pages\MoveCage;
use App\Services\PdaDeviceService;
use App\UserRole;
use Illuminate\Contracts\View\View;

class Move extends MoveCage
{
    public bool $saved = false;

    public string $status = 'idle';

    public ?string $message = null;

    public function scan(string $value): void
    {
        $this->saved = false;
        $this->barcode = $value;
        $this->findCage();
        $this->status = $this->cageId ? 'success' : 'error';
        $this->message = $this->cageId ? 'Cage ditemukan. Pilih lokasi tujuan.' : $this->getErrorBag()->first('barcode');
        $this->dispatch('scan-fed-back', status: $this->status, message: $this->message);
    }

    public function boot(): void
    {
        abort_unless(auth()->user()?->is_active && auth()->user()?->role === UserRole::FORKLIFT_DRIVER && auth()->user()->canWorkRoom(), 403);
        $service = app(PdaDeviceService::class);
        $service->run(auth()->user(), $service->sessionDevice(), fn () => null);
    }

    public function cancelMove(): void
    {
        $this->reset('barcode', 'saved', 'status', 'message');
        $this->updatedBarcode();
    }

    public function move(): void
    {
        $this->saved = false;
        parent::move();
        $this->saved = true;
        $this->status = 'idle';
        $this->message = null;
    }

    public function render(): View
    {
        return view('pda.menus.move');
    }
}
