<?php

namespace App\Filament\Pages;

use App\Services\CageLookupService;
use App\Services\OperationalDataQuery;
use Filament\Pages\Page;
use Livewire\Attributes\Locked;

class OutboundCepat extends Page
{
    protected static bool $shouldRegisterNavigation = false;

    protected static ?string $navigationGroup = 'Outbound';

    protected static ?string $title = 'Outbound Cepat';

    protected ?string $heading = 'Outbound';

    protected static string $view = 'filament.pages.outbound-cepat';

    #[Locked]
    public ?string $scannedCageCode = null;

    #[Locked]
    public string $scanStatus = '';

    public static function canAccess(): bool
    {
        return OutboundWork::canAccess();
    }

    public function scan(string $value): void
    {
        $value = trim($value);
        $cage = $value !== '' && strlen($value) <= 255
            ? app(CageLookupService::class)->resolveActiveCage($value)
            : null;
        $this->scannedCageCode = $cage?->cage_id;
        if (! $cage) {
            $this->scanStatus = 'Cage tidak ditemukan.';

            return;
        }

        $waiting = OperationalDataQuery::awaitingAdminWeigh()->where('cage_id', $cage->id)->exists();
        $this->scanStatus = $waiting
            ? "Cage {$this->scannedCageCode} menunggu timbang."
            : "Cage {$this->scannedCageCode} terdeteksi.";
    }
}
