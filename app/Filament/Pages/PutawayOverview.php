<?php

namespace App\Filament\Pages;

use App\CageStatus;
use App\Models\Cage;
use App\Models\Location;
use Filament\Pages\Page;

class PutawayOverview extends Page
{
    protected static ?string $navigationIcon = 'heroicon-o-arrows-pointing-in';

    protected static ?string $navigationGroup = 'Putaway';

    protected static ?string $navigationLabel = 'Overview';

    protected static ?int $navigationSort = -1;

    protected static ?string $title = 'Overview Putaway';

    protected static string $view = 'filament.pages.putaway-overview';

    public static function canAccess(): bool
    {
        return auth()->user()?->role?->canAccessBackOffice() ?? false;
    }

    public int $cagesPendingPutaway;

    public int $cagesStored;

    public int $emptyLocations;

    public int $fullLocations;

    public float $occupancyPercentage;

    public function mount(): void
    {
        $summary = Location::occupancySummary();

        $this->cagesPendingPutaway = Cage::where('status', CageStatus::PENDING)->count();
        $this->cagesStored = Cage::where('status', CageStatus::STORED)->count();
        $this->emptyLocations = $summary['kosong'];
        $this->fullLocations = $summary['penuh'];
        $this->occupancyPercentage = $summary['persen'];
    }
}
