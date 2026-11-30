<?php

namespace App\Filament\Pages;

use App\CageStatus;
use App\Exceptions\ExpiredStockException;
use App\Models\Pick;
use App\Models\Setting;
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
    public ?array $partialPick = null;

    #[Locked]
    public string $saveError = '';

    public static function canAccess(): bool
    {
        return OutboundWork::canAccess();
    }

    public function scan(string $value): void
    {
        abort_unless(static::canAccess(), 403);
        $this->wholeScan = null;
        $this->saveError = '';
        $value = trim($value);
        $lookup = app(CageLookupService::class);
        $cage = $value !== '' && strlen($value) <= 255
            ? $lookup->resolveActiveCage($value)
            : null;
        if ($this->partialPick && ! $this->partialPick['loaded'] && $this->scannedCage['id'] !== $cage?->id) {
            $this->scanStatus = "Konfirmasi muat cage {$this->partialPick['cage']} sebelum memindai cage berikutnya.";

            return;
        }
        $this->partialPick = null;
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
            'cartons' => $cartons,
            'gross_kg' => (float) $cage->gross_kg,
            'net_kg' => (float) $cage->net_kg,
            'tare_kg' => (float) $cage->tare_kg,
            'tolerance_percent' => Setting::partialWeightTolerancePercent(),
        ];

        if ($pending = app(QuickOutboundService::class)->pendingPartial($cage->id)) {
            $this->showPartial($pending);

            return;
        }

        $waiting = OperationalDataQuery::awaitingAdminWeigh()->where('cage_id', $cage->id)->exists();
        $this->scanStatus = $waiting
            ? "Cage {$this->scannedCageCode} menunggu timbang."
            : "Cage {$this->scannedCageCode} terdeteksi.";
    }

    public function weighPartial(string $token, array $shipment, mixed $amount, mixed $gross, ?string $reason = null, mixed $cartons = null): void
    {
        abort_unless(static::canAccess(), 403);
        $this->saveError = '';
        if ($this->partialPick && $this->partialPick['token'] === $token) {
            return;
        }
        if (! $this->wholeScan || $this->wholeScan['token'] !== $token) {
            $this->saveError = 'Hasil scan sudah berubah. Periksa cage sebelum menyimpan.';

            return;
        }

        try {
            $pick = app(QuickOutboundService::class)->savePartial(
                $this->wholeScan['id'], $this->wholeScan['revision'], $shipment, [
                    'amount' => is_string($amount) ? str_replace(',', '.', $amount) : $amount,
                    'gross_remaining' => is_string($gross) ? str_replace(',', '.', $gross) : $gross,
                    'reason' => $reason,
                    'cartons' => $cartons,
                ], auth()->user(), $token,
            );
            $this->showPartial($pick);
        } catch (ValidationException $error) {
            $this->saveError = collect($error->errors())->flatten()->first();
        } catch (\RuntimeException $error) {
            $this->partialError($error);
        }
    }

    public function loadPartial(string $token): void
    {
        abort_unless(static::canAccess(), 403);
        $this->saveError = '';
        if (! $this->partialPick || $this->partialPick['token'] !== $token) {
            $this->saveError = 'Konfirmasi tidak sesuai dengan hasil timbang cage. Scan ulang cage.';

            return;
        }
        if ($this->partialPick['loaded']) {
            return;
        }
        try {
            $pick = app(QuickOutboundService::class)->confirmPartial($this->partialPick['id'], $token, auth()->user());
            $this->showPartial($pick);
        } catch (ValidationException $error) {
            $this->saveError = collect($error->errors())->flatten()->first();
        } catch (\RuntimeException $error) {
            $this->partialError($error);
        }
    }

    private function showPartial(Pick $pick): void
    {
        $order = $pick->outboundOrder;
        $cage = $pick->cage;
        $byCarton = $pick->outboundLine->uom === 'dus';
        $this->wholeScan = null;
        $this->partialPick = [
            'id' => $pick->id, 'token' => $order->dispatch_token, 'order' => $order->no,
            'cage' => $cage->cage_id, 'loaded' => $pick->gateout_at !== null,
            'unit' => $byCarton ? 'dus' : 'kg',
            'taken' => $byCarton ? $pick->dus_aktual : (float) $pick->net_kg_keluar,
            'taken_kg' => (float) $pick->net_kg_keluar, 'taken_cartons' => $pick->dus_aktual,
            'remaining' => $byCarton ? $cage->jumlah_dus_sisa : (float) $pick->net_kg_sisa,
            'remaining_kg' => (float) $pick->net_kg_sisa, 'remaining_cartons' => $cage->jumlah_dus_sisa,
            'shipment' => $order->only(['no_kendaraan', 'tujuan', 'customer_reference', 'plugin_jam', 'overtime_jam']),
        ];
        $before = $this->partialPick['taken'] + $this->partialPick['remaining'];
        $this->scannedCage['balance'] = Number::format($before, maxPrecision: 2, locale: 'id').' '.$this->partialPick['unit'];
        $this->scannedCage['origin'] = $pick->source_location_code;
        $this->scanStatus = $pick->gateout_at
            ? "Pemuatan {$cage->cage_id} tercatat."
            : "Timbang {$cage->cage_id} tersimpan · Menunggu muat.";
    }

    private function partialError(\RuntimeException $error): void
    {
        $this->saveError = match ($error->getMessage()) {
            'stock-busy' => 'Stok sedang diproses. Coba kembali.',
            'stock-expired' => $error instanceof ExpiredStockException ? $error->userMessage : 'Stok cage sudah kedaluwarsa.',
            'stock-reserved', 'stock-context-changed', 'stock-not-pickable', 'stock-inaccessible', 'already-picked' => 'Status atau saldo cage berubah. Periksa stok lalu scan ulang.',
            'invalid-quantity', 'invalid-weight', 'remaining-weight-zero', 'remaining-weight-not-reduced' => 'Periksa jumlah diambil dan berat kotor sisa cage.',
            default => throw $error,
        };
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
