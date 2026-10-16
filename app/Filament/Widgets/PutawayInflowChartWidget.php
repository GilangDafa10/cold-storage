<?php

namespace App\Filament\Widgets;

use App\CageStatus;
use App\Filament\Widgets\Concerns\HasDashboardPeriod;
use App\Models\Cage;
use Filament\Support\RawJs;
use Filament\Widgets\ChartWidget;

/**
 * Overview Putaway (2026-09-04, user: "visualisasinya yang page page
 * lain dibikin sebagus yang di home dong") -- sebelum widget ini,
 * Overview Putaway cuma punya OccupancyChartWidget yang SNAPSHOT (tidak
 * ikut filter periode apa pun, lihat catatan di sana & di
 * PutawayOverview::filtersForm()). Widget ini yang jadi konsumen NYATA
 * dari filter periode di halaman ini.
 *
 * Tidak ada kolom "tanggal selesai putaway" terpisah di skema `cages`
 * (cuma `tgl_masuk` -- tanggal timbang/inbound) -- jadi widget ini TIDAK
 * berpura-pura tahu KAPAN putaway-nya selesai. Yang dihitung: dari cage
 * yang MASUK (tgl_masuk) di tiap bucket, berapa yang statusnya SEKARANG
 * masih PENDING (durasi tunggu putaway, belum kelar) vs sudah lewat dari
 * PENDING (sudah di-putaway, atau lebih jauh lagi). Ini jujur -- silang
 * antara "kapan datang" (tanggal asli) dan "status sekarang" (posisi
 * asli), bukan tanggal yang direkayasa.
 */
class PutawayInflowChartWidget extends ChartWidget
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
        return 'Cage Masuk — '.$this->period()->rangeLabel();
    }

    public function getDescription(): string
    {
        return 'Cage yang masuk per hari, dipecah berdasarkan status peletakan saat ini.';
    }

    protected function getType(): string
    {
        return 'bar';
    }

    /**
     * @return array{labels: array<int, string>, menunggu: array<int, int>, sudahPutaway: array<int, int>}
     */
    public function computeSeries(): array
    {
        return [
            'labels' => $this->bucketLabels(),
            'menunggu' => $this->bucketCounts(Cage::query()->where('status', CageStatus::PENDING), 'tgl_masuk'),
            'sudahPutaway' => $this->bucketCounts(Cage::query()->where('status', '!=', CageStatus::PENDING), 'tgl_masuk'),
        ];
    }

    protected function getData(): array
    {
        $series = $this->computeSeries();

        return [
            'datasets' => [
                [
                    'label' => 'Sudah Diletakkan',
                    'data' => $series['sudahPutaway'],
                    'backgroundColor' => 'rgba(16, 185, 129, 0.85)',
                    'borderColor' => '#10B981',
                    'borderRadius' => 6,
                    'maxBarThickness' => 28,
                    // Ditumpuk (stacked) -- dua deret ini SUBSET dari cage
                    // yang masuk pada bucket yang sama, bukan dua deret
                    // independen (beda dari GoodsFlowChartWidget/
                    // InboundTrendChartWidget yang side-by-side).
                    'stack' => 'inflow',
                ],
                [
                    'label' => 'Masih Menunggu',
                    'data' => $series['menunggu'],
                    'backgroundColor' => 'rgba(245, 158, 11, 0.85)',
                    'borderColor' => '#F59E0B',
                    'borderRadius' => 6,
                    'maxBarThickness' => 28,
                    'stack' => 'inflow',
                ],
            ],
            'labels' => $series['labels'],
        ];
    }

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
                                Number(context.parsed.y).toLocaleString('id-ID') + ' cage',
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
                        stacked: true,
                        grid: { display: false },
                        ticks: { maxRotation: 45, minRotation: 0, autoSkip: true, maxTicksLimit: 12 },
                    },
                    y: {
                        stacked: true,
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
