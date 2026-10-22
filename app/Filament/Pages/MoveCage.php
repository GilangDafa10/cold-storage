<?php

namespace App\Filament\Pages;

use App\CageStatus;
use App\Models\Cage;
use App\Models\CageLocationMovement;
use App\Models\Location;
use App\Models\User;
use App\Services\CageLookupService;
use App\Services\FloorLocationService;
use App\Services\StackAccessibilityService;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\WithPagination;

class MoveCage extends Page
{
    use WithPagination;

    public string $historySearch = '';

    public string $historyActor = '';

    public string $historyDate = '';

    protected static ?string $navigationIcon = 'heroicon-o-arrows-right-left';

    protected static ?string $navigationGroup = 'Warehouse';

    protected static ?string $title = 'Pindah Lokasi';

    protected static bool $shouldRegisterNavigation = false;

    public function getSubheading(): string
    {
        return 'Pindahkan cage ke lokasi lain dan catat alasan perpindahannya.';
    }

    public string $barcode = '';

    public ?int $cageId = null;

    #[Locked]
    public ?int $sourceLocationId = null;

    public ?int $destinationId = null;

    public ?string $destinationRoom = null;

    public ?string $destinationRow = null;

    public string $reason = '';

    public static function canAccess(): bool
    {
        return auth()->user()?->role?->canScanPutaway() ?? false;
    }

    #[Computed]
    public function cage(): ?Cage
    {
        return $this->cageId ? Cage::with(['cageAsset', 'location', 'product'])->find($this->cageId) : null;
    }

    #[Computed]
    public function destinations(): Collection
    {
        return Location::whereNotNull('baris')->whereNotNull('kolom')->where('status', '!=', 'blocked')
            ->when($this->sourceLocationId, fn ($query) => $query->whereKeyNot($this->sourceLocationId))
            ->hasRoom()->naturalOrder()->get();
    }

    #[Computed]
    public function destinationRooms(): array
    {
        return $this->destinations->pluck('chamber')->filter()->unique()->values()->all();
    }

    #[Computed]
    public function destinationRows(): array
    {
        return $this->destinations->where('chamber', $this->destinationRoom)
            ->map(fn (Location $location) => sprintf('%02d', (int) $location->baris))
            ->unique()->values()->all();
    }

    #[Computed]
    public function destinationColumns(): Collection
    {
        if (blank($this->destinationRoom) || blank($this->destinationRow)) {
            return new Collection;
        }

        return $this->destinations->filter(fn (Location $location) => $location->chamber === $this->destinationRoom
            && sprintf('%02d', (int) $location->baris) === $this->destinationRow)->values();
    }

    public function updatedDestinationRoom(): void
    {
        $this->reset('destinationRow', 'destinationId');
        $this->resetValidation(['destinationRoom', 'destinationRow', 'destinationId']);
        unset($this->destinationRows, $this->destinationColumns);
    }

    public function updatedDestinationRow(): void
    {
        $this->reset('destinationId');
        $this->resetValidation(['destinationRow', 'destinationId']);
        unset($this->destinationColumns);
    }

    #[Computed]
    public function history(): Collection
    {
        return CageLocationMovement::with(['cage.cageAsset', 'fromLocation', 'toLocation', 'user'])->when(! auth()->user()->role->canAccessBackOffice(), fn ($q) => $q->where('user_id', auth()->id()))->latest()->orderByDesc('id')->limit(20)->get();
    }

    #[Computed]
    public function historyActors(): Collection
    {
        $movements = CageLocationMovement::query()->when(! auth()->user()->role->canAccessBackOffice(), fn ($q) => $q->where('user_id', auth()->id()));

        return User::whereIn('id', $movements->select('user_id'))->orderBy('name')->get();
    }

    #[Computed]
    public function historyTable(): LengthAwarePaginator
    {
        $query = CageLocationMovement::with(['cage.cageAsset', 'fromLocation', 'toLocation', 'user'])
            ->when(! auth()->user()->role->canAccessBackOffice(), fn ($q) => $q->where('user_id', auth()->id()));
        $search = trim($this->historySearch);
        if ($search !== '') {
            $query->where(fn ($q) => $q->whereLike('reason', '%'.$search.'%')
                ->orWhereHas('cage.cageAsset', fn ($q) => $q->whereLike('kode', '%'.$search.'%'))
                ->orWhereHas('fromLocation', fn ($q) => $q->whereLike('kode', '%'.$search.'%'))
                ->orWhereHas('toLocation', fn ($q) => $q->whereLike('kode', '%'.$search.'%')));
        }
        if ($this->historyActor !== '') {
            $query->where('user_id', (int) $this->historyActor);
        }
        if ($this->historyDate !== '') {
            $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $this->historyDate);
            if ($date && $date->format('Y-m-d') === $this->historyDate) {
                $query->whereDate('created_at', $this->historyDate);
            } else {
                $query->whereRaw('1 = 0');
            }
        }

        return $query->latest()->orderByDesc('id')->paginate(20, pageName: 'movementHistoryPage');
    }

    public function updatedHistorySearch(): void
    {
        $this->resetHistoryPage();
    }

    public function updatedHistoryActor(): void
    {
        $this->resetHistoryPage();
    }

    public function updatedHistoryDate(): void
    {
        $this->resetHistoryPage();
    }

    protected function resetHistoryPage(): void
    {
        $this->resetPage('movementHistoryPage');
        unset($this->historyTable);
    }

    public function resetHistoryFilters(): void
    {
        $this->reset('historySearch', 'historyActor', 'historyDate');
        $this->resetHistoryPage();
    }

    public function findCage(): void
    {
        abort_unless(static::canAccess(), 403);
        $this->reset('cageId', 'destinationId', 'destinationRoom', 'destinationRow', 'sourceLocationId', 'reason');
        unset($this->cage, $this->destinations, $this->destinationRooms, $this->destinationRows, $this->destinationColumns);
        $this->resetValidation();
        $asset = app(CageLookupService::class)->findAsset(trim($this->barcode));
        $cage = $asset ? Cage::where('cage_asset_id', $asset->id)->whereIn('status', [CageStatus::STORED, CageStatus::PARTIAL])->latest('id')->first() : null;
        if (! $cage) {
            $this->addError('barcode', 'Cage tersimpan tidak ditemukan.');

            return;
        }
        $access = app(StackAccessibilityService::class);
        $stacks = $access->buildStacks(collect([$cage]));
        if (! $access->isTop($cage, $stacks)) {
            $blocker = $access->blocker($cage, $stacks);
            $this->addError('barcode', $blocker
                ? "Cage masih tertutup {$blocker->cage_id}. Pindahkan cage paling atas terlebih dahulu."
                : 'Cage tidak berada pada tumpukan lokasi yang dapat dipindahkan.');

            return;
        }
        $this->cageId = $cage->id;
        $this->sourceLocationId = $cage->location_id;
    }

    public function move(): void
    {
        abort_unless(static::canAccess(), 403);
        $this->validate([
            'cageId' => 'required|integer', 'destinationRoom' => 'required|string',
            'destinationRow' => 'required|string', 'destinationId' => 'required|integer',
            'reason' => 'required|string|min:5|max:1000',
        ], attributes: ['destinationRoom' => 'kamar tujuan', 'destinationRow' => 'baris tujuan', 'destinationId' => 'kolom tujuan']);
        unset($this->destinations, $this->destinationColumns);
        $destination = $this->destinationColumns->firstWhere('id', $this->destinationId);
        if (! $destination) {
            $this->addError('destinationId', 'Pilih kolom yang tersedia pada kamar dan baris tujuan. Muat ulang pilihan jika lokasi berubah.');

            return;
        }
        app(FloorLocationService::class)->move(Cage::findOrFail($this->cageId), $destination, auth()->user(), $this->reason, $this->sourceLocationId);
        $this->reset('barcode', 'cageId', 'destinationId', 'destinationRoom', 'destinationRow', 'sourceLocationId', 'reason');
        unset($this->history, $this->historyTable, $this->historyActors, $this->destinations, $this->cage, $this->destinationRooms, $this->destinationRows, $this->destinationColumns);
        Notification::make()->success()->title('Cage berhasil dipindahkan')->send();
    }

    protected static string $view = 'filament.pages.move-cage';
}
