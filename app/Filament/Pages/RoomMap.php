<?php

namespace App\Filament\Pages;

use App\Models\Location;
use Filament\Pages\Page;
use Illuminate\Database\Eloquent\Collection;
use Livewire\Attributes\Computed;

class RoomMap extends Page
{
    protected static ?string $navigationIcon = 'heroicon-o-map';

    protected static ?string $navigationGroup = 'Inbound';

    protected static ?string $title = 'Peta Kamar';

    protected static bool $shouldRegisterNavigation = false;

    public string $room = '';

    public ?int $selectedLocationId = null;

    public static function canAccess(): bool
    {
        return auth()->user()?->role?->canScanPutaway() ?? false;
    }

    public function mount(): void
    {
        $this->room = Location::orderBy('chamber')->value('chamber') ?? '';
    }

    #[Computed]
    public function rooms(): array
    {
        return Location::orderBy('chamber')->distinct()->pluck('chamber')->all();
    }

    #[Computed]
    public function locations(): Collection
    {
        return Location::where('chamber', $this->room)->withCount('occupyingCages')->naturalOrder()->get();
    }

    #[Computed]
    public function selectedLocation(): ?Location
    {
        return $this->selectedLocationId ? Location::with(['occupyingCages' => fn ($q) => $q->with(['cageAsset', 'product', 'customer'])->orderByDesc('stack_position')->orderByDesc('placed_at')->orderByDesc('id')])->find($this->selectedLocationId) : null;
    }

    public function showLocation(int $id): void
    {
        abort_unless(static::canAccess(), 403);
        $this->selectedLocationId = Location::where('chamber', $this->room)->findOrFail($id)->id;
        $this->dispatch('open-modal', id: 'room-location-detail');
    }

    protected static string $view = 'filament.pages.room-map';
}
