<?php

namespace App\Filament\Widgets;

use App\CageStatus;
use App\Filament\Pages\OutboundWork;
use App\Filament\Pages\ScanPutaway;
use App\Models\Cage;
use App\Models\Invoice;
use App\Models\Pick;
use App\Services\PendingGateOutService;
use Filament\Widgets\Widget;
use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;

/**
 * Insight batch (2026-09-02) — "Perlu Perhatian" di Dashboard. User lapor
 * Overview/Dashboard "kurang banget" informasinya -- angka-angka yang
 * sudah ada semuanya snapshot netral (jumlah), tidak ada satu tempat pun
 * yang bilang "ini yang perlu ditindaklanjuti sekarang". Widget ini
 * mengumpulkan 3 hal yang sudah ADA datanya tapi belum pernah
 * ditampilkan sebagai LIST (cuma count, atau tidak sama sekali):
 * - Cage stock_status Hold/Damaged -- sebelumnya TIDAK ADA di layar
 *   manapun kecuali kolom mentah di Daftar Cage.
 * - Cage mendekati expiry -- sebelumnya cuma ANGKA (OperationalOverviewWidget),
 *   di sini jadi daftar cage-nya biar tau yang mana.
 * - Invoice Terbit (belum lunas) terbaru -- melengkapi tabel "Piutang per
 *   Pelanggan" di InvoicingOverview (yang grouped per customer) dengan
 *   sudut pandang lain: invoice INDIVIDUAL mana yang paling lama nunggak.
 */
class AttentionWidget extends Widget
{
    // 2026-09-23: lazy-loading Filament DIMATIKAN untuk widget ini --
    // ditemukan bug nyata di production: begitu user scroll Dashboard,
    // browser kirim panggilan resume (__lazyLoad) yang gagal dengan
    // "Public method [__lazyLoad] not found" (Livewire\Exceptions\
    // MethodNotFoundException), bikin notifikasi error 500. Diverifikasi
    // BUKAN bug di kode widget ini sendiri (diuji terisolasi lewat
    // Livewire::test(), __lazyLoad jalan normal) -- indikasi kuat isu
    // timing/race Livewire 3.8.5 + Filament 3.3.54 saat beberapa widget
    // lazy resume hampir bersamaan di satu halaman. Data widget Dashboard
    // di app ini kecil (skala demo, puluhan baris per query), jadi
    // manfaat lazy-loading (defer render sampai ke-scroll) minim
    // dibanding risiko error yang ditimbulkannya -- dimatikan di semua
    // widget Dashboard, bukan coba tambal race condition di kode vendor.
    protected static bool $isLazy = false;

    protected static string $view = 'filament.widgets.attention-widget';

    protected int|string|array $columnSpan = 'full';

    protected static ?int $sort = -1;

    public static function canView(): bool
    {
        return auth()->user()?->role?->canAccessBackOffice() ?? false;
    }

    #[Computed]
    public function incompleteSkuSummary(): array
    {
        abort_unless(static::canView(), 403);
        $query = Cage::awaitingSkuCompletion();

        return ['total' => (clone $query)->count(),
            'overdue' => (clone $query)->where('created_at', '<=', now()->subHours(24))->count(),
            'cages' => $query->with(['cageAsset', 'customer'])->orderBy('created_at')->orderBy('id')->limit(5)->get()];
    }

    #[Computed]
    public function forkliftAttention(): array
    {
        abort_unless(static::canView(), 403);
        $pending = Pick::whereNull('gateout_at')
            ->whereHas('outboundOrder', fn ($query) => $query->where('status', 'proses'));
        $putaway = Cage::where(fn ($query) => $query->where('status', CageStatus::PENDING)
            ->orWhere(fn ($query) => $query->where('status', CageStatus::PARTIAL)->whereNotNull('return_pending_at')));
        $openIssue = fn ($query) => $query->whereNull('resolved_at');

        $picks = (clone $pending)->with(['outboundOrder', 'cage.cageAsset', 'cage.customer', 'cage.product', 'pdaUser', 'issues' => fn ($query) => $query->whereNull('resolved_at')->latest('id')])
            ->withExists(['issues as has_open_issue' => $openIssue])
            ->orderByDesc('has_open_issue')->orderByRaw('CASE WHEN pda_device_id IS NULL THEN 1 ELSE 0 END')
            ->orderBy('created_at')->orderBy('id')->limit(5)->get()
            ->map(fn (Pick $pick) => [
                'id' => $pick->id, 'key' => 'pick-'.$pick->id,
                'type' => ! $pick->outboundOrder->zoned_workflow && $pick->picked_at ? 'Menunggu rekonsiliasi'
                    : ($pick->outboundOrder->zoned_workflow && $pick->room_prepared_at ? 'Pemuatan' : 'Pengambilan'),
                'order_no' => $pick->outboundOrder->no, 'code' => $pick->cage?->cage_id ?? 'Cage tidak tersedia',
                'customer' => $pick->cage?->customer?->nama, 'sku' => $pick->cage?->product?->kode,
                'url' => OutboundWork::getUrl(['order' => $pick->outbound_id]), 'link_label' => 'Buka outbound',
                'has_open_issue' => (bool) $pick->has_open_issue, 'issue' => $pick->issues->first()?->reason,
                'claimed' => $pick->pda_device_id !== null, 'operator' => $pick->pdaUser?->name,
                'claimed_at' => $pick->pda_claimed_at, 'waiting_since' => $pick->created_at,
            ]);
        $placements = (clone $putaway)->with(['inboundOrder', 'cageAsset', 'customer', 'product', 'putawayUser'])
            ->orderByRaw('CASE WHEN putaway_claim_token IS NULL THEN 1 ELSE 0 END')
            ->orderByRaw('COALESCE(return_pending_at, created_at)')->orderBy('id')->limit(5)->get()
            ->map(fn (Cage $cage) => [
                'id' => $cage->id, 'key' => 'putaway-'.$cage->id,
                'type' => $cage->return_pending_at ? 'Pengembalian sisa' : 'Peletakan',
                'order_no' => $cage->inboundOrder?->no ?? 'Inbound', 'code' => $cage->cage_id,
                'customer' => $cage->customer?->nama, 'sku' => $cage->product?->kode,
                'url' => ScanPutaway::getUrl(), 'link_label' => 'Buka peletakan',
                'has_open_issue' => false, 'issue' => null,
                'claimed' => $cage->putaway_claim_token !== null, 'operator' => $cage->putawayUser?->name,
                'claimed_at' => $cage->putaway_claimed_at, 'waiting_since' => $cage->return_pending_at ?? $cage->created_at,
            ]);

        return [
            'issues' => (clone $pending)->whereHas('issues', $openIssue)->count(),
            'claimed' => (clone $pending)->whereNotNull('pda_device_id')->count() + (clone $putaway)->whereNotNull('putaway_claim_token')->count(),
            'total' => (clone $pending)->count() + (clone $putaway)->count(),
            'tasks' => $picks->concat($placements)->sortBy([
                ['has_open_issue', 'desc'], ['claimed', 'desc'], ['waiting_since', 'asc'], ['key', 'asc'],
            ])->take(5)->values(),
        ];
    }

    /**
     * Sama dengan OperationalOverviewWidget::EXPIRY_WARNING_DAYS -- 7
     * hari, satu keputusan yang sama dipakai konsisten, bukan angka
     * kedua yang bisa mencong beda.
     */
    protected const EXPIRY_WARNING_DAYS = 7;

    /** @var Collection<int, Cage> */
    public Collection $holdDamagedCages;

    /** @var Collection<int, Cage> */
    public Collection $nearExpiryCages;

    /** @var Collection<int, Cage> */
    public Collection $expiredCages;

    /** @var Collection<int, Invoice> */
    public Collection $oldestUnpaidInvoices;

    public Collection $invoiceExitReviews;

    public array $totals = [];

    public function mount(): void
    {
        $this->refreshSnapshot();
    }

    public function refreshSnapshot(): void
    {
        abort_unless(static::canView(), 403);
        $this->invoiceExitReviews = app(PendingGateOutService::class)->outstandingReviews()->with(['cage.cageAsset', 'outboundOrder'])->orderBy('gateout_recorded_at')->limit(3)->get();
        $this->expiredCages = Cage::expiredStock()
            ->with(['customer', 'product', 'cageAsset'])
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->limit(5)
            ->get();

        // Status "aktif" (masih di gudang) -- sama definisi dengan
        // LaporanStockByLocation::reportQuery()/OperationalOverviewWidget,
        // OUT dikecualikan (sudah keluar, bukan urusan gudang lagi).
        $activeStatuses = [CageStatus::STORED, CageStatus::PARTIAL, CageStatus::PICKED];

        $this->holdDamagedCages = Cage::query()
            ->whereIn('status', $activeStatuses)
            ->whereIn('stock_status', ['Hold', 'Damaged'])
            ->with(['customer', 'product', 'cageAsset'])
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->limit(5)
            ->get();

        $this->nearExpiryCages = Cage::query()
            ->whereIn('status', $activeStatuses)
            ->whereNotNull('expiry_date')
            ->whereBetween('expiry_date', [today(), today()->addDays(static::EXPIRY_WARNING_DAYS)])
            ->with(['customer', 'product', 'cageAsset'])
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->limit(5)
            ->get();

        // Review #1 D-5: cuma status Terbit yang "piutang sungguhan"
        // (Draft belum ditagihkan, Lunas sudah dibayar) -- definisi sama
        // persis dengan InvoicingOverview/InvoicingOverviewStatsWidget.
        //
        // Home menampilkan maksimal lima record terbaru berdasarkan waktu dibuat.
        // Nama properti dipertahankan agar binding widget tetap kompatibel.
        $this->oldestUnpaidInvoices = Invoice::query()
            ->where('status', 'terbit')
            ->with('customer')
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->limit(5)
            ->get();

        $this->totals = [
            'expired' => Cage::expiredStock()->count(),
            'hold' => Cage::whereIn('status', $activeStatuses)->whereIn('stock_status', ['Hold', 'Damaged'])->count(),
            'near' => Cage::whereIn('status', $activeStatuses)->whereNotNull('expiry_date')
                ->whereBetween('expiry_date', [today(), today()->addDays(static::EXPIRY_WARNING_DAYS)])->count(),
            'invoice' => Invoice::where('status', 'terbit')->count(),
        ];
    }
}
