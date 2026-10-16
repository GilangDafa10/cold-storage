<?php

namespace App\Filament\Widgets;

use App\Models\Invoice;
use Filament\Support\RawJs;
use Filament\Widgets\ChartWidget;

/**
 * UI redesign Fase 3 (2026-09-02): breakdown status invoice (Draft/
 * Terbit/Lunas) lebih pas divisualisasikan sebagai doughnut (proporsi
 * dari keseluruhan) daripada sparkline per stat card -- lihat komentar
 * di InvoicingOverviewStatsWidget kenapa sparkline harian TIDAK dipasang
 * di sana.
 *
 * Extend `ChartWidget` langsung (bukan `DoughnutChartWidget` yang sudah
 *
 * @deprecated di Filament v3, cuma alias getType() => 'doughnut').
 *
 * Visual dipoles (2026-09-04, "visualisasinya yang page page lain
 * dibikin sebagus yang di home dong") ke level yang sama dengan
 * CageStatusChartWidget di Home -- lihat catatan sama di
 * OccupancyChartWidget. SENGAJA TETAP snapshot (tidak ikut filter
 * periode InvoicingOverview) -- status draft/terbit/lunas itu posisi
 * pipeline invoice SEKARANG, bukan sesuatu yang "terjadi" di rentang
 * tanggal tertentu.
 */
class InvoiceStatusChartWidget extends ChartWidget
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

    protected static ?string $heading = 'Status Invoice';

    protected static ?string $description = 'Posisi saat ini.';

    // Disamakan dengan RevenueChartWidget (260px) -- keduanya dipasang
    // berdampingan di InvoicingOverview::getWidgets(), beda maxHeight
    // bikin dua kartu chart yang harusnya sejajar jadi beda tinggi.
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
     * @return array{draft: int, terbit: int, lunas: int}
     */
    public function computeCounts(): array
    {
        $counts = Invoice::query()->selectRaw('status, COUNT(*) as total')
            ->groupBy('status')->pluck('total', 'status');

        return collect(['draft', 'terbit', 'lunas'])
            ->mapWithKeys(fn (string $status) => [$status => (int) ($counts[$status] ?? 0)])
            ->all();
    }

    protected function getData(): array
    {
        $counts = $this->computeCounts();

        return [
            'datasets' => [
                [
                    'data' => [$counts['draft'], $counts['terbit'], $counts['lunas']],
                    // Rebrand (2026-09-03): konsisten dengan warna badge
                    // status yang sama di InvoiceResource (draft=gray,
                    // terbit=warning/amber, lunas=success/green) -- Slate
                    // 400 & Emerald 500, sama persis dengan 'gray'/'success'
                    // baru di AdminPanelProvider::colors(), bukan hex
                    // terpisah yang bisa lupa diupdate lagi kalau
                    // palet ganti lagi ke depannya. Amber (terbit) tidak
                    // berubah dari sebelumnya.
                    'backgroundColor' => ['#94A3B8', '#F59E0B', '#10B981'],
                    'borderColor' => '#FAFBFC',
                    'borderWidth' => 2,
                    'hoverOffset' => 6,
                ],
            ],
            'labels' => ['Draft', 'Terbit', 'Lunas'],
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

                                return ' ' + context.label + ': ' + context.parsed + ' invoice (' + share + '%)'
                            },
                        },
                    },
                },
                scales: { x: { display: false }, y: { display: false } },
            }
        JS);
    }
}
