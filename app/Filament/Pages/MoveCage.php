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
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\WithPagination;

class MoveCage extends Page
{
    use WithPagination;

    public string $historySearch = '';

    public string $historyActor = '';

    public string $historyDate = '';

    public int $historyPerPage = 10;

    protected static ?string $navigationIcon = 'heroicon-o-arrows-right-left';

    protected static ?string $navigationGroup = 'Warehouse';

    protected static ?string $title = 'Pindah Lokasi';

    protected static bool $shouldRegisterNavigation = false;

    public function getSubheading(): string
    {
        return 'Pindahkan cage ke lokasi lain dan catat alasan perpindahannya.';
    }

    public string $barcode = '';

    #[Locked]
    public int $suggestionLimit = 20;

    #[Locked]
    public ?int $cageId = null;

    #[Locked]
    public ?string $resolvedBarcode = null;

    #[Locked]
    public ?int $sourceLocationId = null;

    public ?int $destinationId = null;

    public ?string $destinationRoom = null;

    public ?string $destinationRow = null;

    public string $reason = '';

    public static function canAccess(): bool
    {
        return auth()->user()?->canWorkRoom() ?? false;
    }

    #[Computed]
    public function cage(): ?Cage
    {
        return $this->cageId ? Cage::with(['cageAsset', 'location', 'product', 'customer'])->find($this->cageId) : null;
    }

    #[Computed]
    public function cageSuggestions(): array
    {
        $prefix = trim($this->barcode);
        if ($prefix === '' || $this->cageId !== null || mb_strlen($prefix) > 80) {
            return [];
        }
        $cages = Cage::query()->select('cages.*')->join('cage_assets', 'cage_assets.id', '=', 'cages.cage_asset_id')
            ->whereIn('cages.status', [CageStatus::STORED, CageStatus::PARTIAL])->whereNotNull('cages.location_id')
            ->whereRaw('SUBSTR(LOWER(cage_assets.kode), 1, ?) = ?', [mb_strlen($prefix), mb_strtolower($prefix)])
            ->with(['cageAsset', 'customer', 'product', 'location'])
            ->withExists(['picks as has_open_pick' => fn ($query) => $query->whereNull('picked_at')])
            ->orderBy('cage_assets.kode')->orderByDesc('cages.id')->limit($this->suggestionLimit + 1)->get();
        $access = app(StackAccessibilityService::class);
        $stacks = $access->buildStacks($cages);

        return $cages->map(function (Cage $cage) use ($access, $stacks): array {
            $top = $access->isAccessible($cage, $stacks);
            $blocker = $top ? null : $access->blocker($cage, $stacks);

            return [
                'id' => $cage->id, 'code' => $cage->cageAsset->kode,
                'customer' => $cage->customer?->nama,
                'product' => $cage->product?->deskripsi ?? $cage->product?->kode,
                'location' => $cage->location?->kode, 'level' => $cage->stack_position,
                'selectable' => $top && ! $cage->has_open_pick,
                'unavailable_reason' => ! $top ? ($blocker ? 'Tertutup '.$blocker->cage_id : 'Tidak di atas tumpukan') : ($cage->has_open_pick ? 'Sedang dialokasikan' : null),
            ];
        })->all();
    }

    public function selectSuggestedCage(int $id): void
    {
        abort_unless(static::canAccess(), 403);
        $suggestion = collect($this->cageSuggestions)->take($this->suggestionLimit)->firstWhere('id', $id);
        if (! $suggestion || ! $suggestion['selectable']) {
            $this->addError('barcode', $suggestion['unavailable_reason'] ?? 'Pilih cage dari hasil pencarian terbaru.');

            return;
        }
        $this->barcode = $suggestion['code'];
        $this->findCage();
    }

    public function loadMoreCageSuggestions(string $prefix): void
    {
        abort_unless(static::canAccess(), 403);
        if ($this->cageId !== null || trim($prefix) === '' || trim($this->barcode) !== trim($prefix)
            || count($this->cageSuggestions) <= $this->suggestionLimit) {
            return;
        }
        $this->suggestionLimit += 20;
        unset($this->cageSuggestions);
    }

    #[Computed]
    public function locationOptions(): Collection
    {
        return Location::forReceiving()->whereNotNull('baris')->whereNotNull('kolom')->when($this->cage, fn ($q) => $q->forCustomer((int) $this->cage->customer_id))
            ->whereNotNull('chamber')->where('chamber', '!=', '')
            ->withCount(['occupyingCages', 'pendingInboundCages'])
            ->withMax('occupyingCages', 'stack_position')->naturalOrder()->get();
    }

    #[Computed]
    public function selectedDestination(): ?Location
    {
        return $this->destinationId ? $this->locationOptions->firstWhere('id', $this->destinationId) : null;
    }

    #[Computed]
    public function destinationAvailability(): array
    {
        return app(FloorLocationService::class)->destinationAvailability($this->locationOptions, $this->cage);
    }

    #[Computed]
    public function storageWarning(): ?string
    {
        return $this->cage && $this->selectedDestination ? $this->selectedDestination->mixingWarning($this->cage) : null;
    }

    public function chooseDestinationRoom(string $room): void
    {
        abort_unless(static::canAccess(), 403);
        if (! $this->locationOptions->contains(fn ($location) => (string) $location->chamber === $room)) {
            $this->addError('destinationRoom', 'Kamar tidak ditemukan.');

            return;
        }
        if ($this->destinationRoom === $room) {
            return;
        }
        $this->destinationRoom = $room;
        $this->updatedDestinationRoom();
        unset($this->selectedDestination);
    }

    public function chooseDestination(int $id): void
    {
        abort_unless(static::canAccess(), 403);
        $location = $this->locationOptions->firstWhere('id', $id);
        $committed = $location ? $location->occupying_cages_count + $location->pending_inbound_cages_count : 0;
        if (! $location || $location->id === $this->sourceLocationId || $location->status === 'blocked' || $location->isFull($committed)) {
            $this->addError('destinationId', 'Pilih petak yang tersedia dan berbeda dari lokasi asal.');

            return;
        }
        if ($this->cage) {
            try {
                app(FloorLocationService::class)->assertMoveDestination($location, $this->cage);
            } catch (ValidationException $error) {
                $this->addError('destinationId', $error->validator->errors()->first());

                return;
            }
        } elseif (($this->destinationAvailability[$id]['state'] ?? 'unavailable') !== 'available') {
            $this->addError('destinationId', $this->destinationAvailability[$id]['reason'] ?? 'Pilih petak yang tersedia.');

            return;
        }
        $this->destinationRoom = (string) $location->chamber;
        $this->destinationRow = (ctype_digit((string) $location->baris) ? sprintf('%02d', (int) $location->baris) : (string) $location->baris);
        $this->destinationId = $location->id;
        $this->resetValidation(['destinationRoom', 'destinationRow', 'destinationId']);
        unset($this->selectedDestination, $this->destinationRows, $this->destinationColumns);
    }

    public function updatedBarcode(): void
    {
        $this->clearCageSelection();
        unset($this->cageSuggestions);
        $this->resetValidation();
    }

    private function clearCageSelection(): void
    {
        $this->reset('cageId', 'resolvedBarcode', 'destinationId', 'destinationRoom', 'destinationRow', 'sourceLocationId', 'reason', 'suggestionLimit');
        unset($this->cageSuggestions, $this->destinationAvailability, $this->locationOptions);
        unset($this->cage, $this->destinations, $this->destinationRooms, $this->destinationRows, $this->destinationColumns, $this->selectedDestination);
    }

    #[Computed]
    public function destinations(): Collection
    {
        return Location::whereNotNull('baris')->whereNotNull('kolom')->where('status', '!=', 'blocked')->when($this->cage, fn ($q) => $q->forCustomer((int) $this->cage->customer_id))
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
            ->map(fn (Location $location) => (ctype_digit((string) $location->baris) ? sprintf('%02d', (int) $location->baris) : (string) $location->baris))
            ->unique()->values()->all();
    }

    #[Computed]
    public function destinationColumns(): Collection
    {
        if (blank($this->destinationRoom) || blank($this->destinationRow)) {
            return new Collection;
        }

        return $this->destinations->filter(fn (Location $location) => $location->chamber === $this->destinationRoom
            && (ctype_digit((string) $location->baris) ? sprintf('%02d', (int) $location->baris) : (string) $location->baris) === $this->destinationRow)->values();
    }

    public function updatedDestinationRoom(): void
    {
        $this->reset('destinationRow', 'destinationId');
        $this->resetValidation(['destinationRoom', 'destinationRow', 'destinationId']);
        unset($this->destinationRows, $this->destinationColumns);
        unset($this->selectedDestination);
    }

    public function updatedDestinationRow(): void
    {
        $this->reset('destinationId');
        $this->resetValidation(['destinationRow', 'destinationId']);
        unset($this->destinationColumns);
        unset($this->selectedDestination);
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

        return $query->latest()->orderByDesc('id')->paginate(in_array($this->historyPerPage, [10, 25, 50, 100], true) ? $this->historyPerPage : 10, pageName: 'movementHistoryPage');
    }

    public function updatedHistoryPerPage(): void
    {
        if (! in_array($this->historyPerPage, [10, 25, 50, 100], true)) {
            $this->historyPerPage = 10;
        }
        $this->resetHistoryPage();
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
        $this->clearCageSelection();
        $this->resetValidation();
        if ($message = app(CageLookupService::class)->closedReceiptMessage(trim($this->barcode))) {
            $this->addError('barcode', $message);

            return;
        }
        $cage = app(CageLookupService::class)->resolveActiveCage(trim($this->barcode));
        if (! $cage || ! in_array($cage->status, [CageStatus::STORED, CageStatus::PARTIAL], true)) {
            $this->addError('barcode', 'Cage tersimpan tidak ditemukan.');

            return;
        }
        $access = app(StackAccessibilityService::class);
        $stacks = $access->buildStacks(collect([$cage]));
        if (! $access->isAccessible($cage, $stacks)) {
            $blocker = $access->blocker($cage, $stacks);
            $this->addError('barcode', $blocker
                ? "Cage masih tertutup {$blocker->cage_id}. Pindahkan cage paling atas terlebih dahulu."
                : 'Cage tidak berada pada tumpukan lokasi yang dapat dipindahkan.');

            return;
        }
        $this->cageId = $cage->id;
        $this->resolvedBarcode = trim($this->barcode);
        $this->sourceLocationId = $cage->location_id;
        unset($this->cageSuggestions);
    }

    public function move(): void
    {
        abort_unless(static::canAccess(), 403);
        if ($this->resolvedBarcode === null || trim($this->barcode) !== $this->resolvedBarcode) {
            $this->clearCageSelection();
            $this->addError('barcode', 'Scan atau cari cage kembali sebelum konfirmasi.');

            return;
        }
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
        $this->reset('barcode', 'resolvedBarcode', 'cageId', 'destinationId', 'destinationRoom', 'destinationRow', 'sourceLocationId', 'reason', 'suggestionLimit');
        unset($this->cageSuggestions);
        unset($this->locationOptions, $this->selectedDestination, $this->destinationAvailability);
        unset($this->history, $this->historyTable, $this->historyActors, $this->destinations, $this->cage, $this->destinationRooms, $this->destinationRows, $this->destinationColumns);
        Notification::make()->success()->title('Cage berhasil dipindahkan')->send();
    }

    protected static string $view = 'filament.pages.move-cage';
}
