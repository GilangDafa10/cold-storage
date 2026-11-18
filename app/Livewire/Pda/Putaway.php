<?php

namespace App\Livewire\Pda;

use App\Filament\Pages\ScanPutaway;
use App\Models\Location;
use App\Services\PdaDeviceService;
use App\UserRole;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;

class Putaway extends ScanPutaway
{
    public string $blockFilter = '';

    public string $laneFilter = '';

    #[Computed]
    public function locationBlocks(): array
    {
        $options = [];
        foreach ($this->availableLocations as $location) {
            $options[$location->usesBlockLayout() ? $location->block : '__legacy__'] = $location->usesBlockLayout() ? 'Blok '.$location->block : 'Lokasi lama';
        }

        return $options;
    }

    #[Computed]
    public function locationLanes(): array
    {
        return $this->availableLocations->where('block', $this->blockFilter)->pluck('lane')->filter()->unique()->sort()->values()->all();
    }

    #[Computed]
    public function filteredLocations(): Collection
    {
        return $this->availableLocations->filter(fn (Location $location) => ($this->blockFilter === ''
            || ($this->blockFilter === '__legacy__' ? ! $location->usesBlockLayout() : $location->block === $this->blockFilter))
            && ($this->laneFilter === '' || (string) $location->lane === $this->laneFilter))->values();
    }

    public function setKamarFilter(?string $kamar): void
    {
        parent::setKamarFilter($kamar);
        $this->reset('blockFilter', 'laneFilter');
        unset($this->locationBlocks, $this->locationLanes, $this->filteredLocations);
    }

    public function updatedBlockFilter(): void
    {
        $this->reset('laneFilter');
        unset($this->locationLanes, $this->filteredLocations);
    }

    protected function resetFlow(bool $keepMessage = false): void
    {
        parent::resetFlow($keepMessage);
        $this->reset('blockFilter', 'laneFilter');
        unset($this->locationBlocks, $this->locationLanes, $this->filteredLocations);
    }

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
