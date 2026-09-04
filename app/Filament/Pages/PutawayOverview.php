<?php

namespace App\Filament\Pages;

use App\CageStatus;
use App\DashboardPeriod;
use App\Filament\Widgets\OccupancyChartWidget;
use App\Filament\Widgets\PutawayInflowChartWidget;
use App\Filament\Widgets\PutawayOverviewStatsWidget;
use App\Models\Cage;
use App\Models\Location;
use Filament\Forms\Components\ToggleButtons;
use Filament\Forms\Form;
use Filament\Pages\Dashboard\Concerns\HasFiltersForm;
use Filament\Pages\Page;
use Illuminate\Support\Collection;

class PutawayOverview extends Page
{
    use HasFiltersForm;

    protected static ?string $navigationIcon = 'heroicon-o-arrows-pointing-in';

    // Sidebar consolidation (2026-09-04, user minta sidebar dirampingkan):
    // group "Putaway" sebelumnya berdiri sendiri padahal cuma 2 item
    // (Overview + Scan Putaway) -- kekecilan buat jadi group sendiri, dan
    // secara alur bisnis putaway itu kelanjutan langsung dari inbound
    // (system-flow.md: barang masuk -> ditimbang -> cage dibuat -> putaway
    // ke lokasi), juga satu tanggung jawab yang sama dengan Inbound di
    // AGENTS-developer-A.md. Digabung ke group "Inbound".
    //
    // navigationLabel diganti dari 'Overview' jadi 'Overview Putaway' --
    // group "Inbound" SUDAH punya item "Overview" sendiri (InboundOverview,
    // navigationSort -2, dikunci di posisi teratas -- lihat komentar
    // panjang di InboundOverview.php), dua item dengan label sama persis
    // di satu grup akan membingungkan. navigationSort -2 juga dilepas
    // (balik ke default) -- itu cuma dipakai untuk mengunci posisi
    // TERATAS di grup "Putaway" yang lama, sekarang slot itu sudah dipegang
    // InboundOverview.
    protected static ?string $navigationGroup = 'Inbound';

    protected static ?string $navigationLabel = 'Overview Putaway';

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
        return [PutawayOverviewStatsWidget::class, OccupancyChartWidget::class, PutawayInflowChartWidget::class];
    }

    public function getSubheading(): string
    {
        return 'Ringkasan penyimpanan & okupansi gudang — '.$this->period()->rangeLabel().'.';
    }

    protected function period(): DashboardPeriod
    {
        return DashboardPeriod::fromFilter($this->filters['period'] ?? null);
    }

    /**
     * Sama pola dengan InboundOverview::filtersForm(). PutawayOverviewStatsWidget
     * & OccupancyChartWidget SENGAJA TIDAK ikut filter ini (snapshot posisi
     * gudang sekarang, tidak ada histori okupansi harian di skema -- lihat
     * catatan masing-masing widget) -- yang ikut cuma PutawayInflowChartWidget
     * (baru). Presisnya sama dengan Home: filter tetap dipasang di halaman
     * meski tidak SEMUA widget ikut, widget snapshot ditandai "Posisi saat
     * ini" di layar.
     */
    public function filtersForm(Form $form): Form
    {
        return $form->schema([
            ToggleButtons::make('period')
                ->label('Periode')
                ->options(DashboardPeriod::options())
                ->default(DashboardPeriod::default()->value)
                ->grouped()
                ->required()
                ->columnSpanFull(),
        ]);
    }

    public function getWidgetData(): array
    {
        return ['filters' => $this->filters];
    }
}
