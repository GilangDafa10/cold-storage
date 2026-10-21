<?php

namespace App\Filament\Pages;

use App\CageStatus;
use App\Models\Cage;
use App\Models\CageLocationMovement;
use App\Models\Location;
use App\Services\CageLookupService;
use App\Services\FloorLocationService;
use App\Services\StackAccessibilityService;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Database\Eloquent\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;

class MoveCage extends Page
{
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
        return Location::whereNotNull('kolom')->where('status', '!=', 'blocked')->hasRoom()->naturalOrder()->get();
    }

    #[Computed]
    public function history(): Collection
    {
        return CageLocationMovement::with(['cage.cageAsset', 'fromLocation', 'toLocation', 'user'])->when(! auth()->user()->role->canAccessBackOffice(), fn ($q) => $q->where('user_id', auth()->id()))->latest()->limit(20)->get();
    }

    public function findCage(): void
    {
        abort_unless(static::canAccess(), 403);
        $this->reset('cageId', 'destinationId', 'sourceLocationId');
        unset($this->cage);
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
        $this->validate(['cageId' => 'required|integer', 'destinationId' => 'required|integer', 'reason' => 'required|string|min:5|max:1000']);
        app(FloorLocationService::class)->move(Cage::findOrFail($this->cageId), Location::findOrFail($this->destinationId), auth()->user(), $this->reason, $this->sourceLocationId);
        $this->reset('barcode', 'cageId', 'destinationId', 'sourceLocationId', 'reason');
        unset($this->history,$this->destinations,$this->cage);
        Notification::make()->success()->title('Cage berhasil dipindahkan')->send();
    }

    protected static string $view = 'filament.pages.move-cage';
}
