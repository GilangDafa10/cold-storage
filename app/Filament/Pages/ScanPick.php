<?php

namespace App\Filament\Pages;

use App\Models\OutboundOrder;
use App\Models\Pick;
use App\Services\PartialPickService;
use Filament\Pages\Page;
use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Url;

/**
 * Layar Scan Pick (screen 15, prd.md §5.4.1) — mobile, dipakai driver
 * forklift. Alur: pilih Outbound Order -> scan barcode cage -> sistem
 * cocokkan ke pick list -> tampilkan jumlah rencana -> driver input jumlah
 * dus aktual -> kalau kurang dari sisa cage (partial), wajib timbang ulang
 * -> simpan. Logic status/invarian ada di App\Services\PartialPickService,
 * dites terpisah (PartialPickServiceTest) -- halaman ini murni UI + scan
 * matching + idempotency guard di lapisan Livewire (server-side final guard
 * tetap di PartialPickService lewat lockForUpdate).
 *
 * Pakai <x-barcode-scan-input> shared (Fase 0), sama kontrak dengan
 * ScanPutaway: method scan(string $value) + event scan-fed-back.
 */
class ScanPick extends Page
{
    protected static ?string $navigationIcon = 'heroicon-o-qr-code';

    protected static ?string $navigationGroup = 'Outbound';

    protected static ?string $navigationLabel = 'Scan Pick';

    protected static ?string $title = 'Scan Pick';

    protected static string $view = 'filament.pages.scan-pick';

    /**
     * prd.md §4: Forklift Driver "HANYA" Scan Putaway & Scan Pick — juga
     * dibuka untuk Admin/Supervisor (lihat App\UserRole::canScanPick()).
     */
    public static function canAccess(): bool
    {
        return auth()->user()?->role?->canScanPick() ?? false;
    }

    #[Url]
    public ?int $outboundOrderId = null;

    /** cage | confirm-dus | reweigh */
    public string $step = 'cage';

    public ?int $scannedPickId = null;

    public ?int $dusAktual = null;

    public ?float $grossBaru = null;

    /** idle | success | error — prop untuk <x-barcode-scan-input> */
    public string $status = 'idle';

    public ?string $message = null;

    public Collection $recentPicks;

    public function mount(): void
    {
        $this->recentPicks = collect();
    }

    #[Computed]
    public function outboundOrder(): ?OutboundOrder
    {
        return $this->outboundOrderId ? OutboundOrder::with('customer')->find($this->outboundOrderId) : null;
    }

    #[Computed]
    public function selectableOrders(): array
    {
        return OutboundOrder::where('status', 'proses')
            ->orderByDesc('id')
            ->get()
            ->mapWithKeys(fn (OutboundOrder $o) => [$o->id => "{$o->no} — {$o->customer->nama}"])
            ->all();
    }

    public function selectOrder(?int $orderId): void
    {
        $this->outboundOrderId = $orderId;
        $this->resetFlow();
        unset($this->pendingPicks);
    }

    #[Computed]
    public function pendingPicks(): Collection
    {
        if (! $this->outboundOrderId) {
            return collect();
        }

        return Pick::where('outbound_id', $this->outboundOrderId)
            ->whereNull('picked_at')
            ->with(['cage.product', 'cage.location'])
            ->orderBy('id')
            ->get();
    }

    #[Computed]
    public function scannedPick(): ?Pick
    {
        return $this->scannedPickId ? Pick::with(['cage.product'])->find($this->scannedPickId) : null;
    }

    /**
     * Kontrak wajib untuk <x-barcode-scan-input>.
     */
    public function scan(string $value): void
    {
        $value = trim($value);

        if ($value === '') {
            return;
        }

        if (! $this->outboundOrderId) {
            $this->feedback('error', 'Pilih Outbound Order dulu sebelum scan.');

            return;
        }

        $pick = $this->pendingPicks->first(
            fn (Pick $p) => $p->cage->barcode === $value || $p->cage->cage_id === $value
        );

        if (! $pick) {
            $this->feedback('error', 'Barcode cage tidak cocok dengan pick list.');

            return;
        }

        $this->scannedPickId = $pick->id;
        $this->dusAktual = $pick->dus_rencana;
        $this->step = 'confirm-dus';
        $this->feedback('success', "Cage {$pick->cage->cage_id} cocok. Rencana ambil {$pick->dus_rencana} dus (sisa di cage: {$pick->cage->jumlah_dus_sisa} dus).");
    }

    public function confirmDus(): void
    {
        $pick = $this->scannedPick;

        if (! $pick) {
            return;
        }

        if (! is_numeric($this->dusAktual) || $this->dusAktual < 1 || $this->dusAktual > $pick->cage->jumlah_dus_sisa) {
            $this->feedback('error', "Jumlah dus aktual harus antara 1 dan {$pick->cage->jumlah_dus_sisa}.");

            return;
        }

        if ((int) $this->dusAktual === $pick->cage->jumlah_dus_sisa) {
            // Ambil semuanya -- tidak perlu timbang ulang.
            $this->finalize(null);

            return;
        }

        // Partial -- wajib timbang ulang sisa cage dulu.
        $this->step = 'reweigh';
        $this->feedback('idle', null);
    }

    public function confirmReweigh(): void
    {
        if (! is_numeric($this->grossBaru) || $this->grossBaru < 0) {
            $this->feedback('error', 'Berat kotor sisa cage wajib diisi (boleh 0 kalau benar-benar habis).');

            return;
        }

        $this->finalize((float) $this->grossBaru);
    }

    public function cancelReweigh(): void
    {
        $this->grossBaru = null;
        $this->step = 'confirm-dus';
        $this->feedback('idle', null);
    }

    protected function finalize(?float $grossBaruSisa): void
    {
        $pick = $this->scannedPick;

        try {
            $result = app(PartialPickService::class)->execute($pick, (int) $this->dusAktual, $grossBaruSisa, auth()->user());
        } catch (\RuntimeException $e) {
            $this->feedback('error', match ($e->getMessage()) {
                'already-picked' => 'Cage ini sudah discan sebelumnya (kemungkinan scan dobel) — tidak diproses ulang.',
                'invalid-quantity' => 'Jumlah dus atau berat timbang ulang tidak valid.',
                default => 'Gagal memproses pick, coba lagi.',
            });
            $this->resetFlow(keepMessage: true);
            unset($this->pendingPicks);

            return;
        }

        $this->recentPicks->prepend([
            'pick' => $result,
            'cage' => $result->cage,
            'at' => now(),
        ]);

        $this->feedback('success', "Cage {$result->cage->cage_id}: {$result->dus_aktual} dus berhasil dipick.");
        $this->resetFlow(keepMessage: true);
        unset($this->pendingPicks);
    }

    protected function feedback(string $status, ?string $message): void
    {
        $this->status = $status;
        $this->message = $message;
        $this->dispatch('scan-fed-back', status: $status);
    }

    protected function resetFlow(bool $keepMessage = false): void
    {
        $this->step = 'cage';
        $this->scannedPickId = null;
        $this->dusAktual = null;
        $this->grossBaru = null;

        if (! $keepMessage) {
            $this->status = 'idle';
            $this->message = null;
        }
    }
}
