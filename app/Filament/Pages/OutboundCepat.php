<?php

namespace App\Filament\Pages;

use App\CageStatus;
use App\Services\CageLookupService;
use App\Services\OperationalDataQuery;
use App\Services\QuickOutboundService;
use Filament\Pages\Page;
use Illuminate\Support\Number;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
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

    #[Locked]
    public ?array $wholeScan = null;

    #[Locked]
    public ?array $loadedOrder = null;

    #[Locked]
    public string $saveError = '';

    public static function canAccess(): bool
    {
        return OutboundWork::canAccess();
    }

    public function scan(string $value): void
    {
        $this->wholeScan = null;
        $this->saveError = '';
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
        $this->loadedOrder = null;
        $this->wholeScan = [
            'id' => $cage->id,
            'revision' => QuickOutboundService::revision($cage),
            'token' => (string) Str::uuid(),
        ];
        $unit = $cage->product?->outboundUnit();
        $cartons = $cage->jumlah_dus_sisa === null ? null : (int) $cage->jumlah_dus_sisa;
        $showCartons = $unit === 'dus' || ($unit === null && $cartons !== null);
        $balance = $showCartons ? $cartons : (float) $cage->net_kg;
        $location = $cage->location?->kode ?? match (true) {
            $cage->isInTransit() => 'Area transit',
            $cage->status === CageStatus::PENDING => 'Menunggu peletakan',
            default => 'Lokasi belum tersedia',
        };
        $this->scannedCage = [
            'id' => $cage->id,
            'code' => $this->scannedCageCode,
            'customer' => $cage->customer?->nama,
            'sku' => $cage->product?->kode,
            'product' => $cage->product?->deskripsi,
            'lot' => $cage->lot_no,
            'origin' => $location,
            'pick_unit' => $unit,
            'pick_balance' => $unit === null ? null : $balance,
            'balance' => $balance === null ? '—' : Number::format($balance, maxPrecision: 2, locale: 'id').($showCartons ? ' dus' : ' kg'),
        ];

        $waiting = OperationalDataQuery::awaitingAdminWeigh()->where('cage_id', $cage->id)->exists();
        $this->scanStatus = $waiting
            ? "Cage {$this->scannedCageCode} menunggu timbang."
            : "Cage {$this->scannedCageCode} terdeteksi.";
    }

    public function saveWhole(string $token, array $shipment): void
    {
        abort_unless(static::canAccess(), 403);
        if ($this->loadedOrder && $this->loadedOrder['token'] === $token) {
            return;
        }
        if (! $this->wholeScan || $token !== $this->wholeScan['token']) {
            $this->saveError = 'Hasil scan sudah berubah. Periksa cage sebelum menyimpan.';

            return;
        }

        $this->saveError = '';
        try {
            $order = app(QuickOutboundService::class)->saveWhole(
                $this->wholeScan['id'], $this->wholeScan['revision'], $shipment, auth()->user(), $token,
            );
        } catch (ValidationException $error) {
            $this->saveError = collect($error->errors())->flatten()->first();

            return;
        } catch (\RuntimeException $error) {
            if ($error->getMessage() !== 'stock-busy') {
                throw $error;
            }
            $this->saveError = 'Stok sedang diproses. Coba simpan kembali.';

            return;
        }

        $url = route('outbound-orders.delivery-note', ['outboundOrder' => $order, 'preview' => 1]);
        $this->loadedOrder = [
            'no' => $order->no, 'url' => $url, 'token' => $token, 'cage' => $this->scannedCage,
            'plate' => $order->no_kendaraan, 'destination' => $order->tujuan, 'reference' => $order->customer_reference,
        ];
        $this->wholeScan = null;
        $this->scanStatus = "Cage {$this->scannedCage['code']} sudah dimuat.";
        if ($order->wasRecentlyCreated) {
            $this->dispatch('quick-delivery-note-requested', url: $url, componentId: $this->getId());
        }
    }
}
