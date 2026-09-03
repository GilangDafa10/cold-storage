<?php

namespace App\Filament\Widgets;

use App\Models\Invoice;
use Filament\Widgets\ChartWidget;

/**
 * UI redesign Fase 3 (2026-09-02): breakdown status invoice (Draft/
 * Terbit/Lunas) lebih pas divisualisasikan sebagai doughnut (proporsi
 * dari keseluruhan) daripada sparkline per stat card -- lihat komentar
 * di InvoicingOverviewStatsWidget kenapa sparkline harian TIDAK dipasang
 * di sana.
 *
 * Extend `ChartWidget` langsung (bukan `DoughnutChartWidget` yang sudah
 * @deprecated di Filament v3, cuma alias getType() => 'doughnut').
 */
class InvoiceStatusChartWidget extends ChartWidget
{
    protected static ?string $heading = 'Status Invoice';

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
        return [
            'draft' => Invoice::where('status', 'draft')->count(),
            'terbit' => Invoice::where('status', 'terbit')->count(),
            'lunas' => Invoice::where('status', 'lunas')->count(),
        ];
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
                ],
            ],
            'labels' => ['Draft', 'Terbit', 'Lunas'],
        ];
    }
}
