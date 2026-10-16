<?php

namespace App\Filament\Widgets;

use App\Filament\Widgets\Concerns\HasDashboardPeriod;
use App\Models\OutboundOrder;
use App\Models\Pick;
use Filament\Support\RawJs;
use Filament\Widgets\ChartWidget;

/**
 * Overview Outbound (2026-09-04, user: "visualisasinya yang page page
 * lain dibikin sebagus yang di home dong") -- sisi cermin dari
 * InboundTrendChartWidget: sebelum widget ini, Overview Outbound TIDAK
 * punya chart sama sekali, cuma kartu angka. Dua deret JUMLAH: Outbound
 * Order dibuat vs Pick yang SELESAI (picked_at terisi) -- supaya
 * kelihatan rasio order ke pick yang benar-benar tuntas, beda dari
 * "Pick Menunggu" yang snapshot di OutboundOverviewStatsWidget.
 */
class OutboundTrendChartWidget extends ChartWidget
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

    use HasDashboardPeriod;

    protected int|string|array $columnSpan = 1;

    protected static ?string $maxHeight = '320px';

    public static function canView(): bool
    {
        return auth()->user()?->role?->canAccessBackOffice() ?? false;
    }

    public function getHeading(): string
    {
        return 'Tren Outbound — '.$this->period()->rangeLabel();
    }

    public function getDescription(): string
    {
        return 'Outbound order dibuat dibanding pengambilan yang sudah dikonfirmasi.';
    }

    protected function getType(): string
    {
        return 'bar';
    }

    /**
     * @return array{labels: array<int, string>, orders: array<int, int>, picks: array<int, int>}
     */
    public function computeSeries(): array
    {
        return [
            'labels' => $this->bucketLabels(),
            'orders' => $this->bucketCounts(OutboundOrder::query(), 'tanggal'),
            'picks' => $this->bucketCounts(Pick::query()->whereNotNull('picked_at'), 'picked_at'),
        ];
    }

    protected function getData(): array
    {
        $series = $this->computeSeries();

        return [
            'datasets' => [
                [
                    'label' => 'Outbound Order',
                    'data' => $series['orders'],
                    'backgroundColor' => 'rgba(7, 81, 61, 0.85)',
                    'borderColor' => '#07513D',
                    'borderRadius' => 6,
                    'maxBarThickness' => 28,
                ],
                [
                    'label' => 'Pengambilan Selesai',
                    'data' => $series['picks'],
                    'backgroundColor' => 'rgba(16, 185, 129, 0.85)',
                    'borderColor' => '#10B981',
                    'borderRadius' => 6,
                    'maxBarThickness' => 28,
                ],
            ],
            'labels' => $series['labels'],
        ];
    }

    /** Sama pola dengan InboundTrendChartWidget::getOptions(). */
    protected function getOptions(): RawJs
    {
        return RawJs::make(<<<'JS'
            {
                animation: { duration: 600, easing: 'easeOutQuart' },
                interaction: { mode: 'index', intersect: false },
                plugins: {
                    legend: {
                        display: true,
                        position: 'bottom',
                        labels: {
                            usePointStyle: true,
                            pointStyle: 'circle',
                            boxWidth: 8,
                            padding: 16,
                        },
                    },
                    tooltip: {
                        padding: 12,
                        boxPadding: 6,
                        usePointStyle: true,
                        callbacks: {
                            label: (context) => ' ' + context.dataset.label + ': ' +
                                Number(context.parsed.y).toLocaleString('id-ID'),
                        },
                    },
                },
                // User lapor (2026-09-08): label sumbu-X numpuk tidak kebaca di
                // periode 1 Tahun (12 label bulan) -- maxRotation:0 dulu MEMAKSA
                // label selalu horizontal, Chart.js tidak dikasih ruang mundur
                // (rotasi) buat muat lebih banyak label, cuma bisa skip sebagian
                // (autoSkip) yang ternyata tidak cukup untuk 12 label sekaligus.
                // maxRotation:45 kasih Chart.js opsi memiringkan label kalau perlu
                // (tetap 0 derajat di periode dengan sedikit label, mis. 7 Hari).
                scales: {
                    x: {
                        grid: { display: false },
                        ticks: { maxRotation: 45, minRotation: 0, autoSkip: true, maxTicksLimit: 12 },
                    },
                    y: {
                        beginAtZero: true,
                        border: { display: false },
                        ticks: {
                            precision: 0,
                            maxTicksLimit: 6,
                            callback: (value) => Number(value).toLocaleString('id-ID'),
                        },
                    },
                },
            }
        JS);
    }
}
