<?php

namespace App\Filament\Widgets;

use App\CageStatus;
use App\Models\Cage;
use App\Models\Invoice;
use Filament\Widgets\Widget;
use Illuminate\Support\Collection;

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
 * - Invoice Terbit (belum lunas) terlama -- melengkapi tabel "Piutang per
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

    public function mount(): void
    {
        $this->expiredCages = Cage::expiredStock()
            ->with(['customer', 'product'])
            ->orderBy('expiry_date')
            ->limit(5)
            ->get();

        // Status "aktif" (masih di gudang) -- sama definisi dengan
        // LaporanStockByLocation::reportQuery()/OperationalOverviewWidget,
        // OUT dikecualikan (sudah keluar, bukan urusan gudang lagi).
        $activeStatuses = [CageStatus::STORED, CageStatus::PARTIAL, CageStatus::PICKED];

        $this->holdDamagedCages = Cage::query()
            ->whereIn('status', $activeStatuses)
            ->whereIn('stock_status', ['Hold', 'Damaged'])
            ->with(['customer', 'product'])
            ->orderBy('tgl_masuk')
            ->limit(5)
            ->get();

        $this->nearExpiryCages = Cage::query()
            ->whereIn('status', $activeStatuses)
            ->whereNotNull('expiry_date')
            ->whereBetween('expiry_date', [today(), today()->addDays(static::EXPIRY_WARNING_DAYS)])
            ->with(['customer', 'product'])
            ->orderBy('expiry_date')
            ->limit(5)
            ->get();

        // Review #1 D-5: cuma status Terbit yang "piutang sungguhan"
        // (Draft belum ditagihkan, Lunas sudah dibayar) -- definisi sama
        // persis dengan InvoicingOverview/InvoicingOverviewStatsWidget.
        //
        // Diurutkan by COALESCE(jatuh_tempo, periode_akhir) -- Review 3
        // P2 (2026-09-08) menambahkan kolom jatuh_tempo sungguhan
        // (Invoice::umurPiutangHari(), lihat komentar lengkap di
        // LaporanPiutang); sebelumnya diurutkan by periode_akhir (akhir
        // periode BILLING) sebagai proxy karena kolom ini belum ada.
        // COALESCE tetap perlu -- invoice lama sebelum field ini
        // ditambahkan masih NULL jatuh_tempo-nya, fallback ke
        // periode_akhir supaya urutannya tetap masuk akal untuk data
        // lama itu juga.
        $this->oldestUnpaidInvoices = Invoice::query()
            ->where('status', 'terbit')
            ->with('customer')
            ->orderByRaw('COALESCE(jatuh_tempo, periode_akhir)')
            ->limit(5)
            ->get();
    }
}
