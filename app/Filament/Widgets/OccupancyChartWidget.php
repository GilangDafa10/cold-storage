<?php

namespace App\Filament\Widgets;

use App\Models\Location;
use Filament\Support\RawJs;
use Filament\Widgets\ChartWidget;

/**
 * UI redesign Fase 3 (2026-09-02): breakdown okupansi lokasi (Kosong/
 * Sebagian/Penuh) sebagai doughnut -- sama alasan dengan
 * InvoiceStatusChartWidget, proporsi dari keseluruhan lebih pas
 * divisualisasikan sebagai doughnut daripada sparkline harian. Sumber
 * data SAMA PERSIS dengan `Location::occupancySummary()` yang juga
 * dipakai LaporanOkupansi & LocationSuggestionService -- satu sumber
 * kebenaran, tidak dihitung ulang terpisah dengan definisi berbeda.
 *
 * Visual dipoles (2026-09-04, "visualisasinya yang page page lain
 * dibikin sebagus yang di home dong") ke level yang sama dengan
 * CageStatusChartWidget di Home -- animasi masuk, tooltip persentase,
 * border putih antar potongan, legend bertitik. SENGAJA TETAP snapshot
 * (tidak ikut filter periode PutawayOverview) -- okupansi itu posisi
 * lokasi SEKARANG, tidak ada histori okupansi harian di skema, sama
 * alasan dengan CageStatusChartWidget yang juga tidak ikut filter Home.
 */
class OccupancyChartWidget extends ChartWidget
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

    protected static ?string $pollingInterval = '60s';

    protected static ?string $heading = 'Okupansi Lokasi';

    protected static ?string $description = 'Posisi saat ini.';

    protected static ?string $maxHeight = '260px';

    public static function canView(): bool
    {
        return auth()->user()?->role?->canAccessBackOffice() ?? false;
    }

    protected function getType(): string
    {
        return 'doughnut';
    }

    /**
     * @return array{kosong: int, sebagian: int, penuh: int}
     */
    public function computeCounts(): array
    {
        $summary = Location::occupancySummary();

        return [
            'kosong' => $summary['kosong'],
            'sebagian' => $summary['sebagian'],
            'penuh' => $summary['penuh'],
        ];
    }

    protected function getData(): array
    {
        $counts = $this->computeCounts();

        return [
            'datasets' => [
                [
                    'data' => [$counts['kosong'], $counts['sebagian'], $counts['penuh']],
                    // Palet disamakan dengan bar okupansi per chamber di
                    // putaway-overview.blade.php (Slate/Amber/Danger).
                    'backgroundColor' => ['#A8A29E', '#F59E0B', '#DC2626'],
                    'borderColor' => '#FAFBFC',
                    'borderWidth' => 2,
                    'hoverOffset' => 6,
                ],
            ],
            'labels' => ['Kosong', 'Sebagian', 'Penuh'],
        ];
    }

    /**
     * `RawJs` supaya tooltip bisa menampilkan persentase dari total --
     * sama pola dengan CageStatusChartWidget::getOptions() di Home.
     */
    protected function getOptions(): RawJs
    {
        return RawJs::make(<<<'JS'
            {
                cutout: '62%',
                animation: { duration: 600, easing: 'easeOutQuart' },
                plugins: {
                    legend: {
                        display: true,
                        position: 'bottom',
                        labels: {
                            usePointStyle: true,
                            pointStyle: 'circle',
                            boxWidth: 8,
                            padding: 12,
                        },
                    },
                    tooltip: {
                        padding: 12,
                        boxPadding: 6,
                        usePointStyle: true,
                        callbacks: {
                            label: (context) => {
                                const total = context.dataset.data.reduce((sum, value) => sum + value, 0)
                                const share = total > 0 ? Math.round((context.parsed / total) * 100) : 0

                                return ' ' + context.label + ': ' + context.parsed + ' lokasi (' + share + '%)'
                            },
                        },
                    },
                },
                scales: { x: { display: false }, y: { display: false } },
            }
        JS);
    }
}
