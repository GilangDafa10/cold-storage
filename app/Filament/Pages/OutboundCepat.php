<?php

namespace App\Filament\Pages;

use App\CageStatus;
use App\Services\CageLookupService;
use App\Services\OperationalDataQuery;
use Filament\Pages\Page;
use Illuminate\Support\Number;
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
    public ?array $scannedCage = null;

    #[Locked]
    public string $scanStatus = '';

    public static function canAccess(): bool
    {
        return OutboundWork::canAccess();
    }

    public function scan(string $value): void
    {
        $value = trim($value);
        $lookup = app(CageLookupService::class);
        $cage = $value !== '' && strlen($value) <= 255
            ? $lookup->resolveActiveCage($value)
            : null;
        $this->scannedCageCode = $cage?->cage_id;
        if (! $cage) {
            $this->scannedCage = null;
            $this->scanStatus = $lookup->closedReceiptMessage($value) ?? 'Cage tidak ditemukan.';

            return;
        }

        $cage->loadMissing('customer', 'product', 'location');
        $cartons = $cage->jumlah_dus_sisa;
        $location = $cage->location?->kode ?? match (true) {
            $cage->isInTransit() => 'Area transit',
            $cage->status === CageStatus::PENDING => 'Menunggu peletakan',
            default => 'Lokasi belum tersedia',
        };
        $this->scannedCage = [
            'code' => $this->scannedCageCode,
            'customer' => $cage->customer?->nama,
            'sku' => $cage->product?->kode,
            'product' => $cage->product?->deskripsi,
            'lot' => $cage->lot_no,
            'origin' => $location,
            'balance' => $cartons === null
                ? Number::format((float) $cage->net_kg, maxPrecision: 2, locale: 'id').' kg'
                : Number::format((int) $cartons, locale: 'id').' dus',
        ];

        $waiting = OperationalDataQuery::awaitingAdminWeigh()->where('cage_id', $cage->id)->exists();
        $this->scanStatus = $waiting
            ? "Cage {$this->scannedCageCode} menunggu timbang."
            : "Cage {$this->scannedCageCode} terdeteksi.";
    }
}
