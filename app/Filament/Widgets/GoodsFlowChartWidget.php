<?php

namespace App\Filament\Widgets;

use App\Filament\Widgets\Concerns\HasDashboardPeriod;
use App\Models\Cage;
use App\Models\Pick;
use Filament\Support\RawJs;
use Filament\Widgets\ChartWidget;

/**
 * Dashboard/Home (2026-09-04, user minta "grafik grafik visualisasinya
 * pakai yang bagusan lagi"): arus barang MASUK vs KELUAR dalam satuan
 * yang sama (kg) di sepanjang periode yang dipilih.
 *
 * Sebelum widget ini, Home cuma punya sparkline mini di dalam kartu
 * angka -- tidak ada satu pun grafik yang benar-benar bisa dibaca
 * (sumbu, label, dua deret bersanding). Berat masuk & keluar sengaja
 * dipilih sebagai isi grafik utama, bukan jumlah order: keduanya
 * SATUAN SAMA (kg) jadi jujur ditumpuk di satu sumbu Y dan langsung
 * kebaca sebagai "gudang lagi kepenuhan atau lagi kosong" -- sedangkan
 * "jumlah order masuk" vs "jumlah order keluar" itu dua hal yang tidak
 * setara besarannya (satu order inbound bisa 30 cage, satu outbound bisa
 * 1 cage).
 *
 * Definisi angkanya sengaja MENGIKUTI yang sudah ada di app, bukan
 * definisi baru:
 * - Berat masuk = movement IN per siklus cage, dikelompokkan per tgl_masuk.
 *   Berat ini tidak berubah setelah partial pick.
 * - Berat keluar = `picks.net_kg_keluar` di-sum per `picked_at`, sama
 *   persis dengan kartu "Berat Keluar Hari Ini" di
 *   OutboundOverviewStatsWidget.
 *
 * Tipe chart 'bar' (bukan line/area yang lebih "cantik") itu keputusan
 * SADAR: periode "Hari Ini" cuma menghasilkan SATU bucket, dan line
 * chart dengan satu titik kelihatan seperti grafik rusak. Batang
 * berkelompok terbaca wajar di semua granularitas (1, 7, 30, sampai 12
 * bucket). Tipe chart juga tidak bisa diganti dinamis per periode --
 * markup Alpine chart Filament `wire:ignore`, yang diperbarui saat
 * filter berubah cuma `data`-nya (lihat ChartWidget::rendering() ->
 * dispatch 'updateChartData'), `type` tetap dari render pertama.
 */
class GoodsFlowChartWidget extends ChartWidget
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

    protected static ?int $sort = -2;

    protected int|string|array $columnSpan = 1;

    protected static ?string $maxHeight = '320px';

    public static function canView(): bool
    {
        return auth()->user()?->role?->canAccessBackOffice() ?? false;
    }

    public function getHeading(): string
    {
        return 'Arus Barang';
    }

    public function getDescription(): string
    {
        return $this->period()->rangeLabel().' · Selisih berat masuk − keluar, bukan saldo stok.';
    }

    protected function getType(): string
    {
        return 'bar';
    }

    /**
     * @return array{labels: array<int, string>, masuk: array<int, float>, keluar: array<int, float>}
     */
    public function computeSeries(): array
    {
        return [
            'labels' => $this->bucketLabels(),
            'masuk' => $this->bucketSums(Cage::query()->select('tgl_masuk')->withInboundWeight(), 'tgl_masuk', 'inbound_net_kg'),
            'keluar' => $this->bucketSums(Pick::query(), 'picked_at', 'net_kg_keluar'),
        ];
    }

    protected function getData(): array
    {
        $series = $this->computeSeries();

        return [
            'datasets' => [
                [
                    'type' => 'line',
                    'label' => 'Selisih Masuk − Keluar (kg)',
                    'data' => array_map(fn ($masuk, $keluar) => round($masuk - $keluar, 2), $series['masuk'], $series['keluar']),
                    'borderColor' => '#315E7A',
                    'backgroundColor' => '#315E7A',
                    'borderWidth' => 2,
                    'pointRadius' => 3,
                    'cubicInterpolationMode' => 'monotone',
                    'fill' => false,
                    'order' => 0,
                ],
                [
                    'type' => 'bar',
                    'order' => 1,
                    'label' => 'Berat Masuk (kg)',
                    'data' => $series['masuk'],
                    // Warna DISAMAKAN dengan palet panel (lihat
                    // AdminPanelProvider::colors()): primary #07513D &
                    // success Emerald-500 rgb(16,185,129). Ditulis
                    // literal di sini karena Chart.js butuh warna
                    // sungguhan di payload JS, bukan CSS variable --
                    // sama pola dengan RevenueChartWidget yang sudah ada.
                    'backgroundColor' => 'rgba(7, 81, 61, 0.85)',
                    'borderColor' => '#07513D',
                    'borderRadius' => ['topLeft' => 9, 'topRight' => 9, 'bottomLeft' => 0, 'bottomRight' => 0], 'borderSkipped' => 'bottom', 'borderWidth' => 0,
                    'maxBarThickness' => 28,
                ],
                [
                    'type' => 'bar',
                    'order' => 1,
                    'label' => 'Berat Keluar (kg)',
                    'data' => $series['keluar'],
                    'backgroundColor' => 'rgba(16, 185, 129, 0.85)',
                    'borderColor' => '#10B981',
                    'borderRadius' => ['topLeft' => 9, 'topRight' => 9, 'bottomLeft' => 0, 'bottomRight' => 0], 'borderSkipped' => 'bottom', 'borderWidth' => 0,
                    'maxBarThickness' => 28,
                ],
            ],
            'labels' => $series['labels'],
        ];
    }

    /**
     * `RawJs` (bukan array biasa) supaya bisa memasang callback JS untuk
     * format angka ribuan/desimal ala Indonesia di tooltip & sumbu Y --
     * tidak ada cara mendeklarasikan fungsi lewat array PHP. Aman dipakai
     * di `@js()` milik blade chart Filament: `RawJs extends Illuminate\
     * Support\Js`, dan `Js::from()` mengembalikan raw string apa adanya
     * begitu nilainya sudah instance `Js` (bukan di-JSON-encode lagi).
     *
     * `maintainAspectRatio` SENGAJA tidak disentuh -- canvas-nya cuma
     * dibatasi `max-height`, jadi kalau rasio dimatikan tingginya bisa
     * kolaps jadi 0 di sebagian layout.
     */
    protected function getOptions(): RawJs
    {
        return RawJs::make(<<<'JS'
            {
                aspectRatio: 1.2,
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
                                Number(context.parsed.y).toLocaleString('id-ID', {
                                    minimumFractionDigits: 2,
                                    maximumFractionDigits: 2,
                                }) + ' kg',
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
                            callback: (value) => Number(value).toLocaleString('id-ID'),
                        },
                    },
                },
            }
        JS);
    }
}
