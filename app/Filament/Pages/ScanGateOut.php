<?php

namespace App\Filament\Pages;

use App\Exceptions\ExpiredStockException;
use App\Models\Pick;
use App\Services\GateOutService;
use App\Services\PendingGateOutService;
use App\UserRole;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;

/** Konfirmasi keberangkatan per pick, termasuk pencatatan terlambat dengan audit. */
class ScanGateOut extends Page
{
    protected array $extraBodyAttributes = ['class' => 'wms-outbound-screen'];

    protected static ?string $navigationIcon = 'heroicon-o-qr-code';

    protected static ?string $navigationGroup = 'Outbound';

    protected static ?string $navigationLabel = 'Konfirmasi Keluar Gudang';

    protected static ?string $title = 'Konfirmasi Keluar Gudang';

    protected static string $view = 'filament.pages.scan-gate-out';

    public function getExtraBodyAttributes(): array
    {
        return ['class' => 'wms-outbound-screen'.(auth()->user()?->role === UserRole::GATE_SECURITY ? ' wms-gate-operator' : '')];
    }

    public function getSubheading(): string
    {
        return 'Pindai cage untuk mengonfirmasi barang yang sudah keluar gudang.';
    }

    /**
     * prd.md §4: Gate/Security "HANYA" Scan Gate-Out — juga dibuka untuk
     * Admin/Supervisor (lihat App\UserRole::canScanGateOut()).
     */
    public static function canAccess(): bool
    {
        return auth()->user()?->role?->canScanGateOut() ?? false;
    }

    /** idle | success | error — prop untuk <x-barcode-scan-input> */
    public string $status = 'idle';

    public ?string $message = null;

    public Collection $recentGateOuts;

    #[Locked]
    public string $step = 'cage';

    #[Locked]
    public ?int $scannedPickId = null;

    public ?int $selectedPickId = null;

    public ?string $actualExitAt = null;

    public string $exitReason = '';

    public array $invoiceReviewNotes = [];

    public function acknowledgeReview(int $id): void
    {
        abort_unless(auth()->user()?->role === UserRole::SUPERVISOR, 403);
        $this->validate(["invoiceReviewNotes.{$id}" => 'required|string|min:5|max:1000']);
        app(PendingGateOutService::class)->acknowledgeReview(Pick::findOrFail($id), auth()->user(), $this->invoiceReviewNotes[$id]);
        unset($this->invoiceReviewNotes[$id]);
        Notification::make()->success()->title('Hasil peninjauan dicatat')->send();
    }

    public function selectPending(int $id): void
    {
        abort_unless(auth()->user()?->role?->canRecordActualGateOut() ?? false, 403);
        app(PendingGateOutService::class)->query()->findOrFail($id);
        $this->cancelScan();
        $this->selectedPickId = $id;
        $this->actualExitAt = null;
        $this->exitReason = '';
        $this->resetValidation();
    }

    public function confirmActualExit(): void
    {
        abort_unless(auth()->user()?->role?->canRecordActualGateOut() ?? false, 403);
        $this->validate(['selectedPickId' => 'required|integer', 'actualExitAt' => 'required|date', 'exitReason' => 'required|string|min:5|max:1000']);
        $pick = Pick::with('cage.cageAsset')->findOrFail($this->selectedPickId);
        try {
            $pick = app(GateOutService::class)->execute($pick->cage->barcode, auth()->user(), Carbon::parse($this->actualExitAt), $this->exitReason, $pick->id);
        } catch (\RuntimeException $e) {
            if ($e instanceof ValidationException) {
                throw $e;
            }
            $this->addError('actualExitAt', $e instanceof ExpiredStockException ? $e->userMessage : 'Konfirmasi gagal: data telah berubah atau sudah diproses. Muat ulang antrean.');

            return;
        }
        $this->recentGateOuts->prepend(['cage' => $pick->cage, 'pick' => $pick, 'at' => $pick->gateout_at]);
        $this->reset('selectedPickId', 'actualExitAt', 'exitReason');
        unset($this->pendingGateOuts);
        $notification = Notification::make()->title('Waktu keluar sebenarnya tercatat');
        if ($pick->gateout_invoice_review) {
            $notification->warning()->body('Tagihan lama perlu ditinjau. Nominal invoice tidak diubah otomatis.');
        } else {
            $notification->success();
        }
        $notification->send();
    }

    public function mount(): void
    {
        $this->recentGateOuts = collect();
    }

    /**
     * Review 3 S15 (2026-09-08): Scan Putaway punya "Menunggu Putaway
     * (n)" dan Scan Pick punya "Pick List — Menunggu Discan (n)", tapi
     * Gate-Out cuma kotak scan kosong -- petugas gate tidak punya cara
     * melihat cage mana yang SEHARUSNYA keluar hari ini, tidak konsisten
     * dengan dua layar scan lainnya. Antrian di sini: Pick yang sudah
     * discan (picked_at terisi) tapi belum gate-out (gateout_at masih
     * kosong) -- SAMA PERSIS kondisi yang dicek GateOutService::execute()
     * sendiri untuk menentukan pick mana yang sah diproses (satu sumber
     * kebenaran soal "apa yang layak gate-out", bukan query terpisah yang
     * bisa divergen). Diurutkan dari yang paling lama menunggu (picked_at
     * paling awal) -- sama pola FIFO dengan antrian di Scan Putaway/Pick.
     */
    #[Computed]
    public function pendingGateOuts(): Collection
    {
        return Pick::query()
            ->whereNotNull('picked_at')
            ->whereNull('gateout_at')
            ->with(['cage.product', 'cage.customer', 'cage.cageAsset', 'outboundOrder'])
            ->orderBy('picked_at')
            ->limit(20)
            ->get();
    }

    /**
     * Kontrak wajib untuk <x-barcode-scan-input>.
     */
    #[Computed]
    public function scannedPick(): ?Pick
    {
        return $this->scannedPickId ? Pick::with(['cage.product', 'cage.customer', 'cage.cageAsset', 'outboundOrder'])->find($this->scannedPickId) : null;
    }

    public function cancelScan(): void
    {
        $this->reset('step', 'scannedPickId', 'selectedPickId', 'actualExitAt', 'exitReason', 'status', 'message');
        $this->resetValidation();
        unset($this->scannedPick);
    }

    public function scan(string $value): void
    {
        abort_unless(static::canAccess(), 403);
        $value = trim($value);
        if ($value === '' || $this->step !== 'cage' || $this->selectedPickId) {
            return;
        }
        try {
            $pick = app(GateOutService::class)->preview($value, auth()->user());
        } catch (\RuntimeException $e) {
            $this->scanError($e);

            return;
        }
        $this->scannedPickId = $pick->id;
        unset($this->scannedPick);
        $this->step = 'confirm';
        $this->status = 'idle';
        $this->message = null;
        $this->dispatch('scan-fed-back', status: 'success');
    }

    public function confirmExit(): void
    {
        abort_unless(static::canAccess(), 403);
        if ($this->step !== 'confirm' || ! $this->scannedPickId) {
            return;
        }
        unset($this->scannedPick);
        $selected = $this->scannedPick;
        if (! $selected) {
            $this->cancelScan();
            $this->scanError(new \RuntimeException('not-ready'));

            return;
        }
        try {
            // Time is captured by the server only when this button is pressed.
            $pick = app(GateOutService::class)->execute($selected->cage->barcode, auth()->user(), pickId: $selected->id);
        } catch (ValidationException|\RuntimeException $e) {
            $this->cancelScan();
            $this->scanError($e);

            return;
        }
        $this->cancelScan();
        unset($this->pendingGateOuts);
        $this->recentGateOuts->prepend(['cage' => $pick->cage, 'pick' => $pick, 'at' => $pick->gateout_at]);
        $this->status = 'success';
        $this->message = "Cage {$pick->cage->cage_id} berhasil dikonfirmasi keluar gudang.";
        $this->dispatch('scan-fed-back', status: 'success');
    }

    protected function scanError(ValidationException|\RuntimeException $e): void
    {
        $this->status = 'error';
        $this->message = $e instanceof ValidationException ? collect($e->errors())->flatten()->first() : ($e instanceof ExpiredStockException ? $e->userMessage : match ($e->getMessage()) {
            'not-found' => 'Barcode cage tidak ditemukan.',
            'already-out' => 'Cage ini sudah dikonfirmasi keluar gudang sebelumnya (kemungkinan pindai ganda) — tidak diproses ulang.',
            'not-ready' => 'Cage belum siap keluar gudang (pengambilan belum selesai atau statusnya tidak sesuai).',
            'ambiguous-pick' => 'Ada beberapa pengambilan untuk cage ini. Minta Supervisor memilih transaksi yang akan dikonfirmasi.',
            'stock-busy', 'stock-context-changed' => 'Data stok sedang diproses atau berubah. Pindai ulang cage dan coba lagi.',
            default => 'Gagal mengonfirmasi keluar gudang, coba lagi.',
        });
        $this->dispatch('scan-fed-back', status: 'error');
    }
}
