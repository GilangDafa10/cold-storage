<?php

namespace App\Livewire\Pda;

use App\Filament\Pages\MoveCage;
use App\Models\Location;
use App\Services\PdaDeviceService;
use App\UserRole;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Collection;
use Livewire\Attributes\Computed;

class Move extends MoveCage
{
    public bool $saved = false;

    public string $status = 'idle';

    public ?string $message = null;

    public string $destinationLayout = 'legacy';

    public ?string $destinationLane = null;

    #[Computed]
    public function destinationLayouts(): array
    {
        $room = $this->destinations->where('chamber', $this->destinationRoom);

        return array_filter(['block' => $room->contains(fn ($l) => $l->usesBlockLayout()) ? 'Denah blok' : null,
            'legacy' => $room->contains(fn ($l) => ! $l->usesBlockLayout()) ? 'Lokasi lama' : null]);
    }

    private function layoutDestinations(): Collection
    {
        return $this->destinations->where('chamber', $this->destinationRoom)
            ->filter(fn (Location $location) => $this->destinationLayout === 'block' ? $location->usesBlockLayout() : ! $location->usesBlockLayout());
    }

    #[Computed]
    public function destinationRows(): array
    {
        return $this->layoutDestinations()->map(fn ($location) => $this->destinationLayout === 'block' ? $location->block
            : (ctype_digit((string) $location->baris) ? sprintf('%02d', (int) $location->baris) : (string) $location->baris))->unique()->values()->all();
    }

    #[Computed]
    public function destinationLanes(): array
    {
        return $this->layoutDestinations()->where('block', $this->destinationRow)->pluck('lane')->unique()->sort()->values()->all();
    }

    #[Computed]
    public function destinationColumns(): Collection
    {
        $locations = parent::destinationColumns()->filter(fn ($location) => $this->destinationLayout === 'block' ? $location->usesBlockLayout() : ! $location->usesBlockLayout());

        return $this->destinationLayout === 'block'
            ? $locations->filter(fn ($location) => filled($this->destinationLane) && (string) $location->lane === $this->destinationLane)->sortBy('depth')->values()
            : $locations->values();
    }

    public function updatedDestinationRoom(): void
    {
        parent::updatedDestinationRoom();
        $this->reset('destinationLane');
        unset($this->destinationLayouts, $this->destinationLanes);
        $this->destinationLayout = array_key_first($this->destinationLayouts) ?? 'legacy';
    }

    public function updatedDestinationLayout(): void
    {
        $this->reset('destinationRow', 'destinationLane', 'destinationId');
        $this->resetValidation(['destinationRow', 'destinationLane', 'destinationId']);
        unset($this->destinationRows, $this->destinationColumns, $this->destinationLanes, $this->selectedDestination);
    }

    public function updatedDestinationRow(): void
    {
        parent::updatedDestinationRow();
        $this->reset('destinationLane');
        unset($this->destinationLanes);
    }

    public function updatedDestinationLane(): void
    {
        $this->reset('destinationId');
        $this->resetValidation(['destinationId']);
        unset($this->destinationColumns, $this->selectedDestination);
    }

    public function scan(string $value): void
    {
        $this->saved = false;
        $this->reset('destinationLayout', 'destinationLane');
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
        $this->reset('destinationLayout', 'destinationLane');
        $this->updatedBarcode();
    }

    public function move(): void
    {
        $this->saved = false;
        parent::move();
        if ($this->cageId === null) {
            $this->reset('destinationLayout', 'destinationLane');
        }
        $this->saved = true;
        $this->status = 'idle';
        $this->message = null;
    }

    public function render(): View
    {
        return view('pda.menus.move');
    }
}
