<?php

namespace App\Filament\Pages;

use App\Filament\Widgets\InboundOverviewStatsWidget;
use App\Models\InboundOrder;
use Filament\Actions\Action;
use Filament\Pages\Page;
use Illuminate\Support\Collection;

class InboundOverview extends Page
{
    protected static ?string $navigationIcon = 'heroicon-o-arrow-down-tray';

    protected static ?string $navigationGroup = 'Inbound';

    protected static ?string $navigationLabel = 'Overview';

    // User minta "Overview" jadi item PALING ATAS di tiap sub-menu grup
    // (2026-09-02). -1 (nilai sebelumnya) TERNYATA tidak cukup -- itu
    // JUGA nilai default Filament untuk item MANA PUN yang tidak
    // eksplisit set navigationSort sama sekali (lihat
    // NavigationItem::getSort() -> `?? -1`), jadi "Overview" (eksplisit
    // -1) cuma SERI dengan semua item lain di grup yang sama (Cetak
    // Label Cage, Penimbangan, dst -- semuanya tidak pernah di-set,
    // otomatis ikut -1 juga), dan kalah di tie-break (urutan discovery/
    // alfabetis). -2 (jelas lebih kecil dari default -1 mana pun) yang
    // benar-benar menang. Sama pola di 5 *Overview lain (Outbound/
    // Putaway/Invoicing/MasterData/Laporan).
    protected static ?int $navigationSort = -2;

    protected static ?string $title = 'Overview Inbound';

    protected static string $view = 'filament.pages.inbound-overview';

    public static function canAccess(): bool
    {
        return auth()->user()?->role?->canAccessBackOffice() ?? false;
    }

    // UI redesign Fase 3 (2026-09-02): 4 kartu angka (Inbound Order Hari
    // Ini, Cage Dibuat Hari Ini, Cage Menunggu Putaway, Berat Bersih Hari
    // Ini) pindah ke InboundOverviewStatsWidget (StatsOverviewWidget resmi
    // Filament, dapat sparkline chart + animasi masuk gratis) -- lihat
    // getHeaderWidgets() di bawah. Properti publik lama untuk kartu-kartu
    // itu sudah tidak dipakai, dihapus dari sini & dari blade.
    /** @var Collection<int, InboundOrder> */
    public Collection $unfinishedOrders;

    /**
     * Insight batch (2026-09-02) -- "Top Supplier Bulan Ini". Kolom
     * `supplier` di InboundOrder sudah ditangkap sejak awal proyek tapi
     * TIDAK PERNAH ditampilkan di layar/laporan manapun sampai sekarang.
     *
     * @var Collection<int, array{supplier: string, jumlah_order: int}>
     */
    public Collection $topSuppliersThisMonth;

    public function mount(): void
    {
        // UI redesign Fase 3: insight "Inbound Order Belum Selesai" --
        // status dihitung otomatis dari status cage-nya
        // (InboundOrder::syncStatusFromCages(), lihat D-7), jadi ini
        // benar-benar order yang masih ada cage PENDING, bukan asumsi.
        $this->unfinishedOrders = InboundOrder::query()
            ->where('status', '!=', 'selesai')
            ->with('customer')
            ->orderByDesc('tanggal')
            ->limit(5)
            ->get();

        $this->topSuppliersThisMonth = InboundOrder::query()
            ->whereMonth('tanggal', now()->month)
            ->whereYear('tanggal', now()->year)
            ->whereNotNull('supplier')
            ->where('supplier', '!=', '')
            ->get()
            ->groupBy('supplier')
            ->map(fn (Collection $orders, string $supplier) => [
                'supplier' => $supplier,
                'jumlah_order' => $orders->count(),
            ])
            ->sortByDesc('jumlah_order')
            ->values()
            ->take(5);
    }

    protected function getHeaderWidgets(): array
    {
        return [InboundOverviewStatsWidget::class];
    }

    public function getSubheading(): string
    {
        return 'Ringkasan aktivitas inbound & putaway hari ini.';
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('timbang')
                ->label('Timbang & Buat Cage')
                ->icon('heroicon-o-scale')
                ->url(fn () => Penimbangan::getUrl()),
        ];
    }
}
