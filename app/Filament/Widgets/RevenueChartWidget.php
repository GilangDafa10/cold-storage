<?php

namespace App\Filament\Widgets;

use App\Filament\Widgets\Concerns\HasDashboardPeriod;
use App\Models\Invoice;
use Filament\Support\RawJs;
use Filament\Widgets\ChartWidget;

/**
 * Insight batch (2026-09-02) — sebelum widget ini, tidak ada SATU pun
 * tempat di aplikasi yang menunjukkan "uang dari waktu ke waktu" --
 * semua angka invoicing yang ada (draft/terbit/lunas, piutang) itu
 * snapshot TITIK WAKTU SEKARANG, bukan tren.
 *
 * Diganti dari "6 bulan terakhir tetap" ke filter periode (2026-09-04,
 * "visualisasinya yang page page lain dibikin sebagus yang di home
 * dong") -- sekarang pakai HasDashboardPeriod, SAMA pola dengan
 * GoodsFlowChartWidget di Home: bucket harian untuk Hari Ini/7 Hari/30
 * Hari, bucket bulanan untuk 1 Tahun (lihat App\DashboardPeriod::bucketUnit()).
 *
 * Dikelompokkan per `created_at` (bulan/tanggal invoice DIBUAT/diakui),
 * bukan `periode_akhir` (akhir periode billing yang ditagih) -- pilihan
 * ini SENGAJA konsisten dengan definisi yang sudah dipakai
 * InvoicingOverviewStatsWidget (kartu "Invoice {periode}"), bukan
 * definisi kedua yang beda sendiri.
 */
class RevenueChartWidget extends ChartWidget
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

    protected static ?string $maxHeight = '260px';

    public static function canView(): bool
    {
        return auth()->user()?->role?->canAccessBackOffice() ?? false;
    }

    public function getHeading(): string
    {
        return 'Total Invoice — '.$this->period()->rangeLabel();
    }

    protected function getType(): string
    {
        return 'bar';
    }

    /**
     * @return array<int, float> Total per bucket, urut kronologis (paling lama duluan).
     */
    public function computeTotals(): array
    {
        // Billing C7: dikelompokkan per TANGGAL TERBIT invoice (akhir bulan tagihan);
        // invoice lama (belum punya `tanggal`) jatuh kembali ke tanggal dibuat.
        $period = $this->period();

        $rows = Invoice::query()
            ->whereRaw('coalesce(tanggal, created_at) between ? and ?', [$period->start(), $period->end()])
            ->get(['tanggal', 'created_at', 'total']);

        return $this->fillBuckets(
            $rows->groupBy(fn (Invoice $i) => $period->bucketKeyFor($i->tanggalTerbit()))
                ->map(fn ($group) => (float) $group->sum('total')),
            0.0,
        );
    }

    protected function getData(): array
    {
        $totals = $this->computeTotals();

        return [
            'datasets' => [
                [
                    'label' => 'Total Invoice (Rp)',
                    'data' => $totals,
                    // Rebrand (2026-09-03): sama persis dengan 'primary'
                    // baru di AdminPanelProvider::colors() (#07513D).
                    'backgroundColor' => 'rgba(7, 81, 61, 0.85)',
                    'borderColor' => '#07513D',
                    'borderRadius' => 6,
                    'maxBarThickness' => 28,
                ],
            ],
            'labels' => $this->bucketLabels(),
        ];
    }

    /**
     * `RawJs` supaya tooltip & sumbu Y bisa format Rupiah ala Indonesia
     * lewat callback JS -- sama pola dengan GoodsFlowChartWidget::getOptions().
     */
    protected function getOptions(): RawJs
    {
        return RawJs::make(<<<'JS'
            {
                animation: { duration: 600, easing: 'easeOutQuart' },
                interaction: { mode: 'index', intersect: false },
                plugins: {
                    legend: { display: false },
                    tooltip: {
                        padding: 12,
                        boxPadding: 6,
                        usePointStyle: true,
                        callbacks: {
                            label: (context) => ' Rp ' +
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
                            maxTicksLimit: 6,
                            callback: (value) => 'Rp ' + Number(value).toLocaleString('id-ID'),
                        },
                    },
                },
            }
        JS);
    }
}
