<?php

namespace App\Filament\Pages;

use App\CageStatus;
use App\Filament\Widgets\OccupancyChartWidget;
use App\Filament\Widgets\PutawayOverviewStatsWidget;
use App\Models\Cage;
use App\Models\Location;
use Filament\Pages\Page;
use Illuminate\Support\Collection;

class PutawayOverview extends Page
{
    protected static ?string $navigationIcon = 'heroicon-o-arrows-pointing-in';

    protected static ?string $navigationGroup = 'Putaway';

    protected static ?string $navigationLabel = 'Overview';

    protected static ?int $navigationSort = -2;

    protected static ?string $title = 'Overview Putaway';

    protected static string $view = 'filament.pages.putaway-overview';

    public static function canAccess(): bool
    {
        return auth()->user()?->role?->canAccessBackOffice() ?? false;
    }

    // UI redesign Fase 3 (2026-09-02): 5 kartu angka pindah ke
    // PutawayOverviewStatsWidget, breakdown okupansi ke
    // OccupancyChartWidget (doughnut) -- lihat catatan di kedua widget
    // itu.
    /** @var Collection<int, Cage> */
    public Collection $oldestPendingCages;

    /**
     * Insight batch (2026-09-02) -- breakdown okupansi PER CHAMBER.
     * `Location::occupancySummary()` (dipakai OccupancyChartWidget di
     * atas) cuma angka gabungan seluruh gudang -- untuk keputusan
     * operasional ("mau taruh cage baru di chamber mana") itu kurang
     * berguna, chamber mana yang penuh vs kosong lebih actionable.
     *
     * @var Collection<int, array{chamber: string, terpakai: int, kapasitas: int, persen: float}>
     */
    public Collection $occupancyByChamber;

    /** @var Collection<int, Cage> */
    public Collection $holdDamagedCagesInStorage;

    public function mount(): void
    {
        // UI redesign Fase 3: insight "Cage Menunggu Putaway Terlama" --
        // cage PENDING yang paling lama nunggu paling perlu diprioritaskan
        // (bukan sekadar hitungan, tapi identitas cage-nya).
        $this->oldestPendingCages = Cage::query()
            ->where('status', CageStatus::PENDING)
            ->with(['customer', 'product'])
            ->orderBy('tgl_masuk')
            ->limit(5)
            ->get();

        // Definisi "terpakai"/kapasitas SAMA PERSIS dengan
        // Location::occupancySummary() (dipakai juga LaporanOkupansi &
        // LocationSuggestionService) -- cuma di-group per chamber di
        // sini, bukan definisi baru.
        $this->occupancyByChamber = Location::query()
            ->where('status', '!=', 'blocked')
            ->withCount('occupyingCages')
            ->get()
            ->groupBy('chamber')
            ->map(function (Collection $locations, string $chamber) {
                $kapasitas = $locations->sum('kapasitas');
                $terpakai = $locations->sum('occupying_cages_count');

                return [
                    'chamber' => $chamber,
                    'terpakai' => $terpakai,
                    'kapasitas' => $kapasitas,
                    'persen' => $kapasitas > 0 ? round(($terpakai / $kapasitas) * 100, 1) : 0.0,
                ];
            })
            ->sortBy('chamber')
            ->values();

        // Putaway "punya" tampilan fisik gudang -- cage Hold/Damaged yang
        // SUDAH tersimpan (bukan yang masih PENDING) relevan di sini,
        // beda sudut pandang dari AttentionWidget di Dashboard yang
        // gabungan semua status aktif.
        $this->holdDamagedCagesInStorage = Cage::query()
            ->whereIn('status', [CageStatus::STORED, CageStatus::PARTIAL, CageStatus::PICKED])
            ->whereIn('stock_status', ['Hold', 'Damaged'])
            ->with(['customer', 'product', 'location'])
            ->orderBy('tgl_masuk')
            ->limit(5)
            ->get();
    }

    protected function getHeaderWidgets(): array
    {
        return [PutawayOverviewStatsWidget::class, OccupancyChartWidget::class];
    }

    public function getSubheading(): string
    {
        return 'Ringkasan penyimpanan & okupansi gudang.';
    }
}
