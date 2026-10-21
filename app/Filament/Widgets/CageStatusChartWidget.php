<?php

namespace App\Filament\Widgets;

use App\CageStatus;
use App\Models\Cage;
use Filament\Support\RawJs;
use Filament\Widgets\ChartWidget;

/**
 * Dashboard/Home (2026-09-04): sebaran cage yang MASIH DI GUDANG menurut
 * tahap lifecycle-nya (PENDING -> STORED -> PARTIAL/PICKED, lihat
 * App\CageStatus & RULES.md §7).
 *
 * Yang dijawab widget ini dan belum dijawab kartu angka manapun: "isi
 * gudang lagi numpuk di tahap mana". Angka "Total Cage Tersimpan" di
 * OperationalOverviewWidget cuma satu bilangan gabungan -- 40 cage
 * tersimpan rapi vs 40 cage yang 30-nya masih nunggu putaway itu dua
 * kondisi operasional yang sangat berbeda, dan sebelumnya tidak
 * kelihatan bedanya di Home sama sekali.
 *
 * `OUT` SENGAJA tidak ikut: cage yang sudah keluar bukan lagi isi
 * gudang, dan jumlahnya menumpuk terus seiring waktu sehingga akan
 * mendominasi doughnut sampai potongan lain tidak kebaca. Batasan ini
 * konsisten dengan definisi "cage aktif" yang sudah dipakai
 * LaporanStockByLocation::reportQuery() & AttentionWidget, cuma di sini
 * PENDING ikut dihitung (cage yang sudah ditimbang tapi belum di-putaway
 * secara fisik tetap ada barangnya di gudang -- justru itu antrean yang
 * mau ditunjukkan).
 *
 * Widget ini TIDAK ikut filter periode Home -- ini snapshot posisi
 * sekarang, tidak ada histori status harian di skema yang bisa dipakai
 * menghitung "sebaran status 30 hari lalu" secara jujur.
 */
class CageStatusChartWidget extends ChartWidget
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

    protected static ?int $sort = -1;

    protected static ?string $heading = 'Status Cage';

    protected static ?string $description = 'Posisi saat ini · cage aktif';

    protected static ?string $maxHeight = '240px';

    public static function canView(): bool
    {
        return auth()->user()?->role?->canAccessBackOffice() ?? false;
    }

    protected function getType(): string
    {
        return 'doughnut';
    }

    /** Urutan potongan mengikuti urutan lifecycle-nya, bukan besar-kecil angka. */
    protected function statuses(): array
    {
        return [CageStatus::PENDING, CageStatus::STORED, CageStatus::PARTIAL, CageStatus::PICKED];
    }

    /**
     * @return array<string, int> Berkunci value enum (PENDING/STORED/...), termasuk status bernilai 0.
     */
    public function computeCounts(): array
    {
        $counts = Cage::query()
            ->whereIn('status', $this->statuses())
            ->get(['status'])
            ->countBy(fn (Cage $cage) => $cage->status->value);

        return collect($this->statuses())
            ->mapWithKeys(fn (CageStatus $status) => [$status->value => (int) ($counts[$status->value] ?? 0)])
            ->all();
    }

    protected function getData(): array
    {
        $counts = $this->computeCounts();

        return [
            'datasets' => [
                [
                    'data' => array_values($counts),
                    // Warna diambil dari palet panel (AdminPanelProvider::colors()),
                    // BUKAN warna bebas: Amber-500 (warning, "masih
                    // antre"), primary #07513D (tersimpan/normal),
                    // Cyan-500 (info, sebagian diambil), Emerald-500
                    // (success, sudah dipick & siap keluar).
                    'backgroundColor' => ['#F59E0B', '#07513D', '#06B6D4', '#10B981'],
                    'borderColor' => '#FAFBFC',
                    'borderWidth' => 2,
                    'hoverOffset' => 6,
                ],
            ],
            'labels' => collect($this->statuses())->map(fn (CageStatus $status) => $status->label())->all(),
        ];
    }

    /**
     * `RawJs` supaya tooltip bisa menampilkan persentase dari total --
     * butuh callback JS, tidak bisa lewat array PHP. Lihat catatan sama
     * di GoodsFlowChartWidget::getOptions().
     */
    protected function getOptions(): RawJs
    {
        return RawJs::make(<<<'JS'
            {
                aspectRatio: 1,
                cutout: '68%',
                animation: { duration: 600, easing: 'easeOutQuart' },
                plugins: {
                    kentCageSummary: { enabled: true, htmlLegend: true },
                    legend: {
                        display: false,
                        position: 'bottom',
                        align: 'start',
                        onClick: (event, item, legend) => {
                            const chart = legend.chart;
                            chart.$kentFocusedIndex = chart.$kentFocusedIndex === item.index ? null : item.index;
                            chart.setActiveElements(chart.$kentFocusedIndex === null ? [] : [{ datasetIndex: 0, index: chart.$kentFocusedIndex }]);
                            chart.update('none');
                        },
                        labels: {
                            generateLabels: (chart) => chart.data.labels.map((label, index) => ({
                                text: label + ': ' + chart.data.datasets[0].data[index],
                                fillStyle: chart.data.datasets[0].backgroundColor[index],
                                strokeStyle: chart.data.datasets[0].backgroundColor[index],
                                pointStyle: 'circle', index,
                            })),
                            usePointStyle: true,
                            pointStyle: 'circle',
                            boxWidth: 8,
                            font: { size: 11 },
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

                                return ' ' + context.label + ': ' + context.parsed + ' cage (' + share + '%)'
                            },
                        },
                    },
                },
                scales: { x: { display: false }, y: { display: false } },
            }
        JS);
    }
}
