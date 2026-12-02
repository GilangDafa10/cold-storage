<?php

namespace App\Filament\Pages;

use App\CageStatus;
use App\Exceptions\ExpiredStockException;
use App\Models\Cage;
use App\Models\OutboundOrder;
use App\Models\Pick;
use App\Models\Setting;
use App\Services\CageLookupService;
use App\Services\OperationalDataQuery;
use App\Services\QuickOutboundService;
use Filament\Pages\Page;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Number;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;

class OutboundCepat extends Page
{
    protected static bool $shouldRegisterNavigation = true;

    protected static ?string $navigationGroup = 'Outbound Cepat';

    protected static ?string $title = 'Outbound Cepat';

    protected ?string $heading = 'Outbound Cepat';

    protected ?string $subheading = 'Pindai cage di bawah dan catat muatan truk.';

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
    public bool $addingCage = false;

    #[Locked]
    public string $saveError = '';

    public static function canAccess(): bool
    {
        return OutboundWork::canAccess();
    }

    public function getHeader(): ?View
    {
        return view('filament.outbound.quick-header');
    }

    public function mount(): void
    {
        abort_unless(static::canAccess(), 403);
        $service = app(QuickOutboundService::class);
        if ($order = $service->openOrder(auth()->user())) {
            if ($pending = $service->pendingPartialForOrder($order->id, auth()->user())) {
                $this->showPartial($pending);
            } else {
                $this->showOrder($order);
            }
        }
    }

    public function hydrate(): void
    {
        // A tab opened before multi-cage loading still carries the single-cage summary.
        if ($this->loadedOrder && ! isset($this->loadedOrder['cages'])) {
            $token = $this->loadedOrder['token'];
            $order = OutboundOrder::where('dispatch_token', $token)->where('dispatch_user_id', auth()->id())->first();
            $this->loadedOrder = null;
            if ($order) {
                $this->showOrder($order, $token);
            }
        }
    }

    public function scan(string $value): void
    {
        abort_unless(static::canAccess(), 403);
        if ($this->partialPick && ! $this->partialPick['loaded']) {
            $this->scanStatus = "Konfirmasi muat cage {$this->partialPick['cage']} sebelum memindai cage berikutnya.";

            return;
        }
        if ($this->loadedOrder && ! $this->addingCage) {
            $this->scanStatus = $this->loadedOrder['closed']
                ? 'Order selesai. Pilih Mulai truk baru untuk pengiriman berikutnya.'
                : 'Pilih Tambah cage lain ke order ini untuk melanjutkan.';

            return;
        }
        $this->partialPick = null;
        $this->wholeScan = null;
        $this->saveError = '';
        $value = trim($value);
        $lookup = app(CageLookupService::class);
        $cage = $value !== '' && strlen($value) <= 255
            ? $lookup->resolveActiveCage($value)
            : null;
        $loaded = collect($this->loadedOrder['cages'] ?? [])->first(fn (array $row) => $cage
            ? $row['cageId'] === $cage->id
            : in_array($value, $row['scanCodes'], true));
        if ($loaded) {
            $this->reset('scannedCage', 'scannedCageCode');
            $this->scanStatus = "Cage {$loaded['code']} sudah dimuat di order {$this->loadedOrder['no']}.";

            return;
        }
        $this->scannedCageCode = $cage?->cage_id;
        if (! $cage) {
            $this->scannedCage = null;
            $this->scanStatus = $lookup->closedReceiptMessage($value) ?? 'Cage tidak ditemukan.';

            return;
        }

        if ($this->loadedOrder && $this->loadedOrder['customerId'] !== (int) $cage->customer_id) {
            $this->scannedCage = null;
            $this->scannedCageCode = null;
            $this->scanStatus = 'Customer cage berbeda dari customer order ini. Scan cage lain.';

            return;
        }
        $this->showCage($cage);
        if ($pending = app(QuickOutboundService::class)->pendingPartial($cage->id, auth()->user())) {
            if ($this->loadedOrder && $pending->outbound_id !== $this->loadedOrder['id']) {
                $this->reset('scannedCage', 'scannedCageCode');
                $this->scanStatus = 'Cage sedang menunggu konfirmasi muat untuk order lain.';

                return;
            }
            $this->showPartial($pending);

            return;
        }
        $this->wholeScan = [
            'id' => $cage->id,
            'revision' => QuickOutboundService::revision($cage),
            'token' => (string) Str::uuid(),
        ];
        $waiting = OperationalDataQuery::awaitingAdminWeigh()->where('cage_id', $cage->id)->exists();
        $this->scanStatus = $waiting
            ? "Cage {$this->scannedCageCode} menunggu timbang."
            : "Cage {$this->scannedCageCode} terdeteksi.";
    }

    private function showCage(Cage $cage): void
    {
        $this->scannedCageCode = $cage->cage_id;
        $cage->loadMissing('customer', 'product', 'location');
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
                ], auth()->user(), $token, $this->loadedOrder['id'] ?? null,
            );
            $this->showPartial($pick);
            $this->dispatch('outbound-label-requested',
                url: route('inbound-cages.label', ['cage' => $pick->cage_id, 'revision' => $pick->cage->label_revision]),
                componentId: $this->getId(),
            );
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
        if (($this->scannedCage['id'] ?? null) !== $cage->id) {
            $this->showCage($cage);
        }
        $loaded = $pick->gateout_at !== null;
        $token = $pick->quick_load_token ?? $order->dispatch_token;
        if ($order->isQuickLoadOpen() || $loaded) {
            $this->showOrder($order, $token);
        }
        $this->addingCage = false;
        $byCarton = $pick->outboundLine->uom === 'dus';
        $this->wholeScan = null;
        $this->partialPick = [
            'id' => $pick->id, 'token' => $token, 'order' => $order->no,
            'cage' => $cage->cage_id, 'loaded' => $loaded,
            'unit' => $byCarton ? 'dus' : 'kg',
            'taken' => $byCarton ? $pick->dus_aktual : (float) $pick->net_kg_keluar,
            'taken_kg' => (float) $pick->net_kg_keluar, 'taken_cartons' => $pick->dus_aktual,
            'remaining' => $byCarton ? $cage->jumlah_dus_sisa : (float) $pick->net_kg_sisa,
            'remaining_kg' => (float) $pick->net_kg_sisa, 'remaining_cartons' => $cage->jumlah_dus_sisa,
            'label_url' => route('inbound-cages.label', $cage),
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
                $this->wholeScan['id'], $this->wholeScan['revision'], $shipment, auth()->user(), $token, $this->loadedOrder['id'] ?? null,
            );
        } catch (ValidationException|\RuntimeException $error) {
            $this->showActionError($error);

            return;
        }

        $this->showOrder($order, $token);
        $this->addingCage = false;
        $this->wholeScan = null;
        $this->scanStatus = "Cage {$this->scannedCage['code']} sudah dimuat.";
    }

    public function addCage(): void
    {
        if (! $this->loadedOrder || $this->loadedOrder['closed'] || ($this->partialPick && ! $this->partialPick['loaded'])) {
            return;
        }

        $this->reset('scannedCageCode', 'scannedCage', 'wholeScan', 'partialPick', 'saveError');
        $this->addingCage = true;
        $this->scanStatus = 'Scan cage berikutnya untuk order '.$this->loadedOrder['no'].'.';
    }

    public function cancelAdd(): void
    {
        if ($this->addingCage) {
            $this->reset('scannedCageCode', 'scannedCage', 'wholeScan', 'saveError', 'addingCage', 'scanStatus');
        }
    }

    public function finishOrder(): void
    {
        abort_unless(static::canAccess(), 403);
        if (! $this->loadedOrder || $this->loadedOrder['closed'] || $this->wholeScan || ($this->partialPick && ! $this->partialPick['loaded'])) {
            return;
        }

        try {
            $order = app(QuickOutboundService::class)->finish($this->loadedOrder['id'], auth()->user());
        } catch (ValidationException|\RuntimeException $error) {
            $this->showActionError($error);

            return;
        }
        $this->showOrder($order);
        $this->reset('addingCage', 'saveError', 'scanStatus');
        if ($order->wasChanged('quick_load_state')) {
            $this->dispatch('quick-delivery-note-requested', url: $this->loadedOrder['url'], componentId: $this->getId());
        }
    }

    private function showActionError(ValidationException|\RuntimeException $error): void
    {
        if ($error instanceof ValidationException) {
            $this->saveError = collect($error->errors())->flatten()->first();
        } elseif ($error->getMessage() === 'stock-busy') {
            $this->saveError = 'Stok sedang diproses. Coba lagi.';
        } else {
            throw $error;
        }
    }

    private function showOrder(OutboundOrder $order, ?string $token = null): void
    {
        $closed = ! $order->isQuickLoadOpen();
        $picks = $order->picks()->whereNotNull('gateout_at')->with(['cage.cageAsset', 'outboundLine.product'])->orderBy('id')->get();
        $this->loadedOrder = [
            'id' => $order->id, 'no' => $order->no, 'closed' => $closed, 'token' => $token,
            'url' => $closed ? route('outbound-orders.delivery-note', ['outboundOrder' => $order, 'preview' => 1]) : null,
            'customerId' => (int) $order->customer_id, 'customer' => $order->customer->nama,
            'plate' => $order->no_kendaraan, 'destination' => $order->tujuan, 'reference' => $order->customer_reference,
            'shipment' => $order->only(['no_kendaraan', 'tujuan', 'customer_reference', 'plugin_jam', 'overtime_jam']),
            'cages' => $picks->map(function (Pick $pick): array {
                $line = $pick->outboundLine;
                $cartons = $line->uom === 'dus';
                $quantity = $cartons ? $pick->dus_aktual : (float) $pick->net_kg_keluar;

                return [
                    'id' => $pick->id, 'cageId' => $pick->cage_id, 'scanCodes' => $pick->cage->scanCodes(),
                    'code' => $pick->cage->cage_id, 'sku' => $line->product->kode,
                    'lot' => $pick->cage->lot_no,
                    'quantity' => Number::format($quantity, maxPrecision: 2, locale: 'id').($cartons ? ' dus' : ' kg'),
                    'remainingLabel' => $pick->admin_weighed_at && $pick->cage->status !== CageStatus::OUT
                        && ($pick->cage->jumlah_dus_sisa ?? (float) $pick->cage->net_kg) > 0
                        ? route('inbound-cages.label', $pick->cage) : null,
                ];
            })->all(),
        ];
    }
}
