<?php

namespace App\Filament\Widgets;

use App\Models\Invoice;
use Filament\Widgets\ChartWidget;
use Illuminate\Support\Collection;

/**
 * Insight batch (2026-09-02) — sebelum widget ini, tidak ada SATU pun
 * tempat di aplikasi yang menunjukkan "uang dari waktu ke waktu" --
 * semua angka invoicing yang ada (draft/terbit/lunas, piutang) itu
 * snapshot TITIK WAKTU SEKARANG, bukan tren. Untuk halaman yang
 * intinya soal uang, itu gap yang cukup besar.
 *
 * Dikelompokkan per BULAN `created_at` (bulan invoice DIBUAT/diakui),
 * bukan `periode_akhir` (akhir periode billing yang ditagih) -- pilihan
 * ini SENGAJA konsisten dengan definisi "Invoice Bulan Ini" yang sudah
 * dipakai `InvoicingOverviewStatsWidget`/`InvoicingOverview::mount()`
 * sebelumnya (keduanya sama-sama pakai created_at), bukan definisi
 * ketiga yang beda sendiri.
 */
class RevenueChartWidget extends ChartWidget
{
    protected static ?string $heading = 'Total Invoice per Bulan (6 Bulan Terakhir)';

    protected static ?string $maxHeight = '260px';

    public static function canView(): bool
    {
        return auth()->user()?->role?->canAccessBackOffice() ?? false;
    }

    protected function getType(): string
    {
        return 'bar';
    }

    protected const MONTHS = 6;

    /**
     * @return array<int, float> MONTHS elemen, urut kronologis (bulan
     *                           terlama duluan), termasuk bulan tanpa invoice sama sekali (0).
     */
    public function computeMonthlyTotals(): array
    {
        $from = now()->subMonths(static::MONTHS - 1)->startOfMonth();

        $byMonth = Invoice::query()
            ->where('created_at', '>=', $from)
            ->get(['created_at', 'total'])
            ->groupBy(fn (Invoice $invoice) => $invoice->created_at->format('Y-m'))
            ->map(fn (Collection $invoices) => (float) $invoices->sum('total'));

        $totals = [];

        for ($i = static::MONTHS - 1; $i >= 0; $i--) {
            $key = now()->subMonths($i)->format('Y-m');
            $totals[$key] = (float) ($byMonth[$key] ?? 0);
        }

        return $totals;
    }

    protected function getData(): array
    {
        $totals = $this->computeMonthlyTotals();

        return [
            'datasets' => [
                [
                    'label' => 'Total Invoice (Rp)',
                    'data' => array_values($totals),
                    // Rebrand (2026-09-03): sama persis dengan 'primary'
                    // baru di AdminPanelProvider::colors() (#0A5CA8, bukan
                    // oranye lama).
                    'backgroundColor' => '#0A5CA8',
                ],
            ],
            'labels' => collect(array_keys($totals))
                ->map(fn (string $ym) => \Illuminate\Support\Carbon::createFromFormat('Y-m', $ym)->translatedFormat('M Y'))
                ->all(),
        ];
    }
}
