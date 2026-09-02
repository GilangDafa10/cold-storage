<?php

namespace App\Filament\Pages;

use App\CageStatus;
use App\Filament\Widgets\OccupancyChartWidget;
use App\Filament\Widgets\PutawayOverviewStatsWidget;
use App\Models\Cage;
use Filament\Pages\Page;
use Illuminate\Support\Collection;

class PutawayOverview extends Page
{
    protected static ?string $navigationIcon = 'heroicon-o-arrows-pointing-in';

    protected static ?string $navigationGroup = 'Putaway';

    protected static ?string $navigationLabel = 'Overview';

    protected static ?int $navigationSort = -1;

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
