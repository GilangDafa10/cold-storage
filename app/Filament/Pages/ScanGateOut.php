<?php

namespace App\Filament\Pages;

use App\Exceptions\ExpiredStockException;
use App\Models\OutboundOrder;
use App\Models\Pick;
use App\Services\GateOutService;
use App\Services\PendingGateOutService;
use App\UserRole;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\WithPagination;

/** Konfirmasi keberangkatan per pick, termasuk pencatatan terlambat dengan audit. */
class ScanGateOut extends Page
{
    use WithPagination;

    public string $monitorSearch = '';

    public string $monitorStage = 'all';

    public string $monitorDate = 'last3';

    public string $monitorDesktopDate = 'last3';

    #[Locked]
    public string $monitorStart = '';

    #[Locked]
    public string $monitorEnd = '';

    public string $monitorDateDraft = 'last3';

    public string $monitorStartDraft = '';

    public string $monitorEndDraft = '';

    public bool $monitorLegacy = false;

    #[Locked]
    public ?int $monitorOrderId = null;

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

    public function boot(): void
    {
        abort_unless(static::canAccess(), 403);
    }

    public static function shouldRegisterNavigation(): bool
    {
        return auth()->user()?->role === UserRole::GATE_SECURITY;
    }

    public static function getNavigationLabel(): string
    {
        return 'Pantauan Keluar';
    }

    public function getTitle(): string
    {
        return auth()->user()?->role === UserRole::GATE_SECURITY ? 'Pantauan Keluar' : 'Koreksi Keluar Transaksi Lama';
    }

    public function getView(): string
    {
        return auth()->user()?->role === UserRole::GATE_SECURITY ? 'filament.pages.gate-monitor' : static::$view;
    }

    private function monitorQuery(): Builder
    {
        abort_unless(auth()->user()?->role === UserRole::GATE_SECURITY, 403);

        return OutboundOrder::query()->whereHas('picks')
            ->where(fn ($q) => $q->whereIn('status', ['proses', 'selesai'])->orWhereHas('picks', fn ($picks) => $picks->whereNotNull('picked_at')));
    }

    private function monitorLegacyQuery(Builder $query, bool $legacy): Builder
    {
        $pending = fn ($picks) => $picks->whereNotNull('picked_at')->whereNull('gateout_at');

        return $legacy ? $query->whereHas('picks', $pending) : $query->whereDoesntHave('picks', $pending);
    }

    private function monitorDateQuery(Builder $query, string $date): Builder
    {
        $range = $this->monitorDateRange($date);

        return $range ? $query->whereDate('tanggal', '>=', $range[0])->whereDate('tanggal', '<=', $range[1]) : $query;
    }

    private function monitorDateRange(string $date): ?array
    {
        $today = today('Asia/Jakarta');

        return match ($date) {
            'last3' => [$today->copy()->subDays(2)->toDateString(), $today->toDateString()],
            'last7' => [$today->copy()->subDays(6)->toDateString(), $today->toDateString()],
            'month' => [$today->copy()->subMonthNoOverflow()->addDay()->toDateString(), $today->toDateString()],
            'today' => [$today->toDateString(), $today->toDateString()],
            'all' => null,
            'custom' => [$this->monitorStart, $this->monitorEnd],
            default => abort(422),
        };
    }

    #[Computed]
    public function monitorPeriodLabel(): string
    {
        $label = match ($this->monitorDate) {
            'last3' => '3 hari terakhir', 'last7' => '7 hari terakhir',
            'month' => '1 bulan terakhir', 'all' => 'Semua tanggal', 'custom' => 'Rentang tanggal',
            default => abort(422),
        };
        $range = $this->monitorDateRange($this->monitorDate);

        return $range ? $label.' · '.Carbon::parse($range[0])->translatedFormat('d M Y').' – '.Carbon::parse($range[1])->translatedFormat('d M Y') : $label;
    }

    public function monitorEmptyState(): array
    {
        if (trim($this->monitorSearch) !== '') {
            return ['title' => 'Pengiriman tidak ditemukan', 'description' => 'Coba kata pencarian lain atau ubah periode.'];
        }

        $period = match ($this->monitorDate) {
            'last3' => ' dalam 3 hari terakhir',
            'last7' => ' dalam 7 hari terakhir',
            'month' => ' dalam 1 bulan terakhir',
            'today' => ' hari ini',
            'custom' => ' dalam rentang tanggal ini',
            default => '',
        };
        $stage = match ($this->monitorStage) {
            'waiting' => ' yang menunggu dimuat',
            'out' => ' yang selesai dimuat',
            default => '',
        };

        return ['title' => 'Tidak ada pengiriman'.$stage.$period, 'description' => 'Pilih periode lain untuk melihat pengiriman.'];
    }

    public function openMonitorFilters(): void
    {
        $this->resetValidation();
        $this->monitorDateDraft = $this->monitorDate;
        [$this->monitorStartDraft, $this->monitorEndDraft] = $this->monitorDateRange($this->monitorDate) ?? $this->monitorDateRange('last3');
        $this->dispatch('open-modal', id: 'gate-monitor-filters');
    }

    public function selectMonitorPeriod(string $period): void
    {
        abort_unless(in_array($period, ['last3', 'last7', 'month'], true), 422);
        $this->monitorDesktopDate = $period;
        $this->updatedMonitorDesktopDate();
    }

    public function updatedMonitorDesktopDate(): void
    {
        abort_unless(in_array($this->monitorDesktopDate, ['last3', 'last7', 'month', 'all', 'custom'], true), 422);
        $this->resetValidation();
        $this->monitorDateDraft = $this->monitorDesktopDate;
        if ($this->monitorDesktopDate === 'custom') {
            [$this->monitorStartDraft, $this->monitorEndDraft] = $this->monitorDateRange($this->monitorDate) ?? $this->monitorDateRange('last3');
        } else {
            $this->applyMonitorFilters();
        }
    }

    public function applyMonitorFilters(): void
    {
        $this->validate([
            'monitorDateDraft' => ['required', 'in:last3,last7,month,all,custom'],
            ...($this->monitorDateDraft === 'custom' ? [
                'monitorStartDraft' => ['required', 'date_format:Y-m-d'],
                'monitorEndDraft' => ['required', 'date_format:Y-m-d', 'after_or_equal:monitorStartDraft'],
            ] : []),
        ], [
            'monitorStartDraft.required' => 'Pilih tanggal awal.',
            'monitorEndDraft.required' => 'Pilih tanggal akhir.',
            'monitorStartDraft.date_format' => 'Tanggal awal tidak valid.',
            'monitorEndDraft.date_format' => 'Tanggal akhir tidak valid.',
            'monitorEndDraft.after_or_equal' => 'Tanggal akhir harus sama atau setelah tanggal awal.',
        ]);
        $this->monitorDate = $this->monitorDateDraft;
        $this->monitorDesktopDate = $this->monitorDate;
        $this->monitorStart = $this->monitorDate === 'custom' ? $this->monitorStartDraft : '';
        $this->monitorEnd = $this->monitorDate === 'custom' ? $this->monitorEndDraft : '';
        $this->updatedMonitorFilters();
        $this->dispatch('close-modal', id: 'gate-monitor-filters');
    }

    private function monitorStatusQuery(Builder $query, string $stage): Builder
    {
        abort_unless(in_array($stage, ['all', 'waiting', 'out'], true), 422);
        $incomplete = fn ($picks) => $picks->whereNull('picked_at')->orWhereNull('gateout_at');

        return match ($stage) {
            'out' => $query->where('status', 'selesai')->whereDoesntHave('picks', $incomplete),
            'waiting' => $query->where(fn ($q) => $q->where('status', '!=', 'selesai')->orWhereHas('picks', $incomplete)),
            default => $query,
        };
    }

    public function setMonitorStage(string $stage): void
    {
        abort_unless(in_array($stage, ['all', 'waiting', 'out', 'legacy'], true), 422);
        if ($stage === 'legacy') {
            $this->monitorLegacy = true;
            $this->monitorDate = 'all';
            $this->monitorDesktopDate = 'all';
            $this->monitorStage = 'all';
        } else {
            $this->monitorStage = $stage;
        }
        $this->updatedMonitorFilters();
    }

    public function updatedMonitorSearch(): void
    {
        $this->updatedMonitorFilters();
    }

    public function updatedMonitorStage(): void
    {
        $this->updatedMonitorFilters();
    }

    public function updatedMonitorDate(): void
    {
        $this->monitorDesktopDate = $this->monitorDate;
        $this->updatedMonitorFilters();
    }

    private function updatedMonitorFilters(): void
    {
        $this->resetPage('monitorPage');
        unset($this->monitorRows, $this->monitorCounts, $this->monitorPeriodLabel);
    }

    public function toggleMonitorLegacy(): void
    {
        $this->monitorLegacy = ! $this->monitorLegacy;
        $this->monitorDate = $this->monitorLegacy ? 'all' : 'last3';
        $this->monitorDesktopDate = $this->monitorDate;
        $this->monitorStage = 'all';
        $this->updatedMonitorFilters();
    }

    public function resetMonitorFilters(): void
    {
        $this->reset('monitorSearch', 'monitorStage', 'monitorLegacy');
        $this->resetMonitorPeriod();
    }

    public function resetMonitorPeriod(): void
    {
        $this->reset('monitorDate', 'monitorDesktopDate', 'monitorStart', 'monitorEnd', 'monitorDateDraft', 'monitorStartDraft', 'monitorEndDraft');
        $this->resetValidation();
        $this->updatedMonitorFilters();
    }

    public function selectMonitorSummary(string $stage): void
    {
        $this->resetMonitorFilters();
        $this->setMonitorStage($stage);
    }

    public function refreshMonitor(): void
    {
        unset($this->monitorRows, $this->monitorCounts, $this->monitorTodayCounts, $this->monitorOrder);
    }

    #[Computed]
    public function monitorRows(): LengthAwarePaginator
    {
        $query = $this->monitorStatusQuery($this->monitorDateQuery($this->monitorLegacyQuery($this->monitorQuery(), $this->monitorLegacy), $this->monitorDate), $this->monitorStage);
        $search = mb_strtolower(trim($this->monitorSearch));
        if ($search !== '') {
            $query->where(fn ($q) => $q
                ->whereRaw('LOWER(no) LIKE ?', ['%'.$search.'%'])
                ->orWhereRaw('LOWER(COALESCE(no_kendaraan, \'\')) LIKE ?', ['%'.$search.'%'])
                ->orWhereRaw('LOWER(COALESCE(tujuan, \'\')) LIKE ?', ['%'.$search.'%'])
                ->orWhereHas('customer', fn ($q) => $q->whereRaw('LOWER(nama) LIKE ?', ['%'.$search.'%']))
                ->orWhereHas('picks.cage.cageAsset', fn ($q) => $q->whereRaw('LOWER(kode) LIKE ?', ['%'.$search.'%']))
                ->orWhereHas('picks.cage.product', fn ($q) => $q->whereRaw('LOWER(kode) LIKE ?', ['%'.$search.'%'])->orWhereRaw('LOWER(deskripsi) LIKE ?', ['%'.$search.'%'])));
        }

        return $query->with(['customer',
            'picks' => fn ($q) => $q->select('id', 'outbound_id', 'cage_id', 'dus_rencana', 'net_kg_rencana', 'dus_aktual', 'net_kg_keluar', 'picked_at', 'picked_by', 'gateout_at', 'gateout_by')->orderBy('id'),
            'picks.cage.cageAsset', 'picks.cage.product', 'picks.pickedBy', 'picks.gateoutBy'])
            ->orderByDesc('tanggal')->orderByDesc('id')->paginate(12, pageName: 'monitorPage');
    }

    #[Computed]
    public function monitorCounts(): array
    {
        $query = $this->monitorDateQuery($this->monitorLegacyQuery($this->monitorQuery(), $this->monitorLegacy), $this->monitorDate);

        return ['all' => (clone $query)->count(),
            'waiting' => $this->monitorStatusQuery(clone $query, 'waiting')->count(),
            'out' => $this->monitorStatusQuery(clone $query, 'out')->count(),
            'legacy' => $this->monitorLegacyQuery($this->monitorQuery(), true)->count()];
    }

    #[Computed]
    public function monitorTodayCounts(): array
    {
        $query = $this->monitorDateQuery($this->monitorLegacyQuery($this->monitorQuery(), false), 'today');

        return ['waiting' => $this->monitorStatusQuery(clone $query, 'waiting')->count(),
            'out' => $this->monitorStatusQuery(clone $query, 'out')->count()];
    }

    public function monitorSummary(OutboundOrder $order): array
    {
        $groups = $order->picks->groupBy('cage_id');
        $loaded = $groups->filter(fn ($picks) => $picks->every(fn ($pick) => $pick->picked_at && $pick->gateout_at))->count();
        $legacy = $order->picks->contains(fn ($pick) => $pick->picked_at && ! $pick->gateout_at);
        $complete = $groups->isNotEmpty() && $loaded === $groups->count() && $order->status === 'selesai';

        return ['total' => $groups->count(), 'loaded' => $loaded, 'complete' => $complete, 'legacy' => $legacy,
            'label' => $legacy ? 'Perlu rekonsiliasi' : ($complete ? 'Selesai dimuat' : 'Menunggu dimuat'),
            'time' => $order->picks->max('gateout_at')];
    }

    public function openMonitorOrder(int $id): void
    {
        $this->monitorOrderId = $this->monitorQuery()->findOrFail($id)->id;
        unset($this->monitorOrder);
        $this->dispatch('open-modal', id: 'gate-monitor-detail');
    }

    #[Computed]
    public function monitorOrder(): ?OutboundOrder
    {
        return $this->monitorOrderId ? $this->monitorQuery()->with(['customer',
            'picks' => fn ($q) => $q->select('id', 'outbound_id', 'cage_id', 'dus_rencana', 'net_kg_rencana', 'dus_aktual', 'net_kg_keluar', 'picked_at', 'picked_by', 'gateout_at', 'gateout_by')->orderBy('id'),
            'picks.cage.cageAsset', 'picks.cage.product', 'picks.pickedBy', 'picks.gateoutBy'])->find($this->monitorOrderId) : null;
    }

    public function getSubheading(): string
    {
        return auth()->user()?->role === UserRole::GATE_SECURITY ? 'Pantau pengeluaran yang difinalisasi Forklift.' : 'Rekonsiliasi pengambilan lama dan catat waktu keluar sebenarnya dengan alasan.';
    }

    /**
     * prd.md §4: Gate/Security "HANYA" Scan Gate-Out — juga dibuka untuk
     * Admin/Supervisor (lihat App\UserRole::canScanGateOut()).
     */
    public static function canAccess(): bool
    {
        return auth()->user()?->is_active && (auth()->user()?->role?->canViewGateOut() ?? false);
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

    #[Locked]
    public ?int $reviewPickId = null;

    #[Computed]
    public function invoiceReviews(): LengthAwarePaginator
    {
        abort_unless(auth()->user()?->role?->canAccessBackOffice() ?? false, 403);
        $query = app(PendingGateOutService::class)->outstandingReviews()
            ->with(['cage.cageAsset', 'outboundOrder']);
        if ($this->reviewPickId) {
            $query->orderByRaw('CASE WHEN id = ? THEN 0 ELSE 1 END', [$this->reviewPickId]);
        }

        $paginator = $query->orderBy('gateout_recorded_at')->orderBy('id')->paginate(5, pageName: 'invoiceReviewsPage');
        if ($paginator->currentPage() > $paginator->lastPage()) {
            $this->setPage($paginator->lastPage(), 'invoiceReviewsPage');

            return $query->paginate(5, pageName: 'invoiceReviewsPage', page: $paginator->lastPage());
        }

        return $paginator;
    }

    public function acknowledgeReview(int $id): void
    {
        abort_unless(auth()->user()?->role === UserRole::SUPERVISOR, 403);
        $this->validate(["invoiceReviewNotes.{$id}" => 'required|string|min:5|max:1000']);
        app(PendingGateOutService::class)->acknowledgeReview(Pick::findOrFail($id), auth()->user(), $this->invoiceReviewNotes[$id]);
        unset($this->invoiceReviewNotes[$id]);
        if ($this->reviewPickId === $id) {
            $this->reviewPickId = null;
        }
        unset($this->invoiceReviews);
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
        if (request()->has('review') && auth()->user()?->role?->canAccessBackOffice()) {
            $id = filter_var(request()->query('review'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
            if ($id && app(PendingGateOutService::class)->outstandingReviews()->whereKey($id)->exists()) {
                $this->reviewPickId = $id;
                $this->resetPage('invoiceReviewsPage');
            } else {
                Notification::make()->warning()->title('Kasus sudah ditinjau atau tidak tersedia')->send();
            }
        }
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
        abort_unless(auth()->user()?->is_active && (auth()->user()?->role?->canScanGateOut() ?? false), 403);
        $value = trim($value);
        if ($value === '' || $this->step !== 'cage' || $this->selectedPickId) {
            return;
        }
        try {
            $pick = app(GateOutService::class)->preview($value, auth()->user());
        } catch (ValidationException|\RuntimeException $e) {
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
        abort_unless(auth()->user()?->is_active && (auth()->user()?->role?->canScanGateOut() ?? false), 403);
        if ($this->step !== 'confirm' || ! $this->scannedPickId) {
            return;
        }
        $this->exitReason = trim($this->exitReason);
        $this->validate(['exitReason' => 'required|string|min:5|max:1000'], [
            'exitReason.required' => 'Isi alasan koreksi keluar.',
            'exitReason.min' => 'Alasan koreksi minimal 5 karakter.',
            'exitReason.max' => 'Alasan koreksi maksimal 1000 karakter.',
        ]);
        unset($this->scannedPick);
        $selected = $this->scannedPick;
        if (! $selected) {
            $this->cancelScan();
            $this->scanError(new \RuntimeException('not-ready'));

            return;
        }
        try {
            // Time is captured by the server only when this button is pressed.
            $pick = app(GateOutService::class)->execute($selected->cage->barcode, auth()->user(), reason: $this->exitReason, pickId: $selected->id);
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
