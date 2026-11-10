<?php

namespace App\Filament\Pages;

use App\Filament\Resources\CageResource;
use App\Models\Cage;
use App\Models\Location;
use Filament\Pages\Page;
use Illuminate\Database\Eloquent\Collection;
use Livewire\Attributes\Computed;

class RoomMap extends Page
{
    protected static ?string $navigationIcon = 'heroicon-o-building-storefront';

    protected static ?string $navigationGroup = 'Warehouse';

    protected static ?string $navigationLabel = 'Warehouse';

    protected static ?string $title = 'Peta Kamar';

    protected static bool $shouldRegisterNavigation = true;

    public function getSubheading(): string
    {
        return 'Lihat ketersediaan lokasi dan tumpukan cage di setiap kamar penyimpanan.';
    }

    public static function getNavigationItems(): array
    {
        $items = parent::getNavigationItems();

        foreach ($items as $item) {
            $item->isActiveWhen(fn (): bool => request()->routeIs(
                static::getRouteName(),
                MoveCage::getRouteName(),
                WarehouseStock::getRouteName(),
                CageResource::getRouteBaseName().'.*',
            ));
        }

        return $items;
    }

    public static function getNavigationUrl(): string
    {
        return static::getUrl();
    }

    public string $room = '';

    public ?int $selectedLocationId = null;

    public ?int $selectedCageId = null;

    public static function canAccess(): bool
    {
        return auth()->user()?->role?->canScanPutaway() ?? false;
    }

    public function mount(): void
    {
        $this->room = ''; // Empty selection shows the entire warehouse.
    }

    #[Computed]
    public function rooms(): array
    {
        return Location::orderBy('chamber')->distinct()->pluck('chamber')->all();
    }

    #[Computed]
    public function locations(): Collection
    {
        return Location::query()->when($this->room !== '', fn ($q) => $q->where('chamber', $this->room))
            ->with('assignedCustomer')->withCount('occupyingCages')
            ->with(['occupyingCages' => fn ($q) => $q->select('id', 'location_id', 'stack_position', 'cage_asset_id', 'customer_id', 'product_id')
                ->with(['cageAsset.palletType:id,nama', 'customer:id,nama', 'product:id,kode,deskripsi'])])
            ->naturalOrder()->get();
    }

    #[Computed]
    public function mapData(): array
    {
        $lanes = $this->locations->filter->usesBlockLayout()->groupBy(fn (Location $location) => $location->chamber.'|'.$location->block.'|'.$location->lane);

        return $this->locations->map(function (Location $location) use ($lanes): array {
            $front = $location->usesBlockLayout()
                ? $lanes->get($location->chamber.'|'.$location->block.'|'.$location->lane, collect())->filter(fn ($cell) => $cell->depth < $location->depth)
                : collect();
            $blockers = $front->filter(fn ($cell) => $cell->occupying_cages_count > 0)->pluck('kode')->values()->all();
            $missingFront = $location->usesBlockLayout() && $front->count() !== $location->depth - 1;
            $sideAccessible = ! $missingFront && $blockers === [];

            return [
                'id' => $location->id,
                'code' => $location->kode,
                'room' => $location->chamber,
                'row' => $location->usesBlockLayout() ? $location->block : (int) $location->baris,
                'block' => $location->block,
                'lane' => $location->lane,
                'depth' => $location->depth,
                'position_number' => $location->position_number,
                'rack_code' => $location->rack_code, 'rack_column' => $location->rack_column,
                'rack_level' => $location->rack_level, 'max_weight_kg' => $location->max_weight_kg,
                'side_accessible' => $sideAccessible,
                'side_blockers' => $blockers,
                'access_message' => $missingFront ? 'Petak depan belum terdaftar. Akses belakang belum dapat dipastikan.'
                    : ($blockers ? 'Akses terhalang petak '.implode(', ', $blockers).'. Kosongkan petak depan terlebih dahulu.' : null),
                'column' => (int) $location->kolom,
                'count' => $location->occupying_cages_count,
                'capacity' => $location->kapasitas,
                'location_type' => $location->location_type === 'rack' ? 'Rak' : 'Lantai',
                'storage_zone' => $location->storage_zone,
                'assigned_customer' => $location->assignedCustomer?->nama,
                'tone' => $location->status === 'blocked' ? 'blocked' : ($location->isFull($location->occupying_cages_count) ? 'full' : ($location->occupying_cages_count ? 'occupied' : 'empty')),
                'levels' => $location->occupyingCages->pluck('stack_position')->filter(fn ($level) => $level > 0)->map(fn ($level) => (int) $level)->values()->all(),
                'cages' => $location->occupyingCages->map(fn ($cage): array => [
                    'id' => $cage->id,
                    'level' => (int) $cage->stack_position,
                    'code' => $cage->cageAsset?->kode,
                    'customer' => $cage->customer?->nama,
                    'sku' => $cage->product?->kode,
                    'type' => $cage->cageAsset?->palletType?->nama,
                    'shape' => $cage->cageAsset?->palletType?->mapShape() ?? 'neutral',
                ])->values()->all(),
            ];
        })->all();
    }

    #[Computed]
    public function selectedLocation(): ?Location
    {
        return $this->selectedLocationId ? Location::with(['occupyingCages' => fn ($q) => $q->with(['cageAsset.palletType', 'product', 'customer'])->orderByDesc('stack_position')->orderByDesc('placed_at')->orderByDesc('id')])->find($this->selectedLocationId) : null;
    }

    public function showLocation(int $id): void
    {
        abort_unless(static::canAccess(), 403);
        $this->selectedLocationId = Location::query()->when($this->room !== '', fn ($q) => $q->where('chamber', $this->room))->findOrFail($id)->id;
        $this->selectedCageId = null;
        unset($this->selectedLocation, $this->selectedCage);
        $this->dispatch('open-modal', id: 'room-location-detail');
    }

    #[Computed]
    public function selectedCage(): ?Cage
    {
        return $this->selectedCageId ? $this->selectedLocation?->occupyingCages->firstWhere('id', $this->selectedCageId) : null;
    }

    public function showCage(int $locationId, int $cageId): void
    {
        abort_unless(static::canAccess(), 403);
        $location = Location::query()->when($this->room !== '', fn ($q) => $q->where('chamber', $this->room))->findOrFail($locationId);
        $cage = $location->occupyingCages()->findOrFail($cageId);
        $this->selectedLocationId = $location->id;
        $this->selectedCageId = $cage->id;
        unset($this->selectedLocation, $this->selectedCage);
        $this->dispatch('open-modal', id: 'room-location-detail');
    }

    protected static string $view = 'filament.pages.room-map';
}
