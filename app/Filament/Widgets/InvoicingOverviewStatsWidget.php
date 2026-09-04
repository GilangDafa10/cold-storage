<?php

namespace App\Filament\Widgets;

use App\Filament\Widgets\Concerns\HasDashboardPeriod;
use App\Models\Invoice;
use App\Models\RateCard;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

/**
 * UI redesign Fase 3 (2026-09-02): pindahan dari grid kartu statis di
 * invoicing-overview.blade.php.
 *
 * Filter periode (2026-09-04, "visualisasinya yang page page lain
 * dibikin sebagus yang di home dong"): CUMA kartu "Invoice {periode}"
 * yang ikut filter (dulu "Invoice Bulan Ini", terkunci ke bulan
 * kalender) -- draft/terbit/lunas/piutang/tarif aktif TETAP snapshot,
 * SENGAJA tidak ikut. Alasannya sama dengan yang sudah didokumentasikan
 * sebelumnya: draft/terbit/lunas itu status PIPELINE invoice yang ada
 * SEKARANG (mau lihat periode berapa pun, satu invoice yang sama tetap
 * status yang sama, jadi "Draft 7 Hari" tidak ada artinya), piutang itu
 * saldo AR sekarang (bukan sesuatu yang terjadi di suatu tanggal), tarif
 * aktif itu hitungan master data. Breakdown status yang lebih pas untuk
 * chart tetap di InvoiceStatusChartWidget (doughnut, juga snapshot).
 */
class InvoicingOverviewStatsWidget extends StatsOverviewWidget
{
    use HasDashboardPeriod;

    public static function canView(): bool
    {
        return auth()->user()?->role?->canAccessBackOffice() ?? false;
    }

    /**
     * @return array{invoices: array{current: int, previous: int}, draft: int, terbit: int, lunas: int, outstanding: float, total_rate_cards: int}
     */
    public function computeStats(): array
    {
        return [
            'invoices' => $this->countWithComparison(Invoice::query(), 'created_at'),
            'draft' => Invoice::where('status', 'draft')->count(),
            'terbit' => Invoice::where('status', 'terbit')->count(),
            'lunas' => Invoice::where('status', 'lunas')->count(),
            // Review #1 D-5: sama definisi dengan InvoicingOverview lama --
            // Draft belum benar-benar "piutang" (belum ditagihkan), Lunas
            // sudah dibayar, jadi cuma status Terbit yang dihitung.
            'outstanding' => (float) Invoice::where('status', 'terbit')->sum('total'),
            'total_rate_cards' => RateCard::count(),
        ];
    }

    /**
     * @param  array<int, int|float>  $values
     * @return array<int, int|float>|null
     */
    protected function sparkline(array $values): ?array
    {
        return $this->period()->bucketCount() > 1 ? $values : null;
    }

    protected function getStats(): array
    {
        $stats = $this->computeStats();
        $suffix = $this->period()->label();

        return [
            // Icon (2026-09-03, "halaman lain dibuat eye catching juga")
            // -- lihat catatan sama di OutboundOverviewStatsWidget.
            Stat::make("Invoice {$suffix}", $stats['invoices']['current'])
                ->icon('heroicon-o-document-text')
                ->chart($this->sparkline($this->bucketCounts(Invoice::query(), 'created_at')))
                ->description($this->deltaDescription($stats['invoices']['current'], $stats['invoices']['previous']))
                ->descriptionIcon($this->deltaIcon($stats['invoices']['current'], $stats['invoices']['previous']))
                ->color('primary'),
            Stat::make('Draft', $stats['draft'])
                ->icon('heroicon-o-document')
                ->description('Posisi saat ini')
                ->color('gray'),
            Stat::make('Terbit', $stats['terbit'])
                ->icon('heroicon-o-paper-airplane')
                ->description('Posisi saat ini')
                ->color('warning'),
            Stat::make('Lunas', $stats['lunas'])
                ->icon('heroicon-o-document-check')
                ->description('Posisi saat ini')
                ->color('success'),
            Stat::make('Piutang Belum Lunas', 'Rp '.number_format($stats['outstanding'], 0, ',', '.'))
                ->icon('heroicon-o-document-currency-dollar')
                ->description('Posisi saat ini')
                ->color($stats['outstanding'] > 0 ? 'warning' : 'success'),
            Stat::make('Tarif Aktif', $stats['total_rate_cards'])
                ->icon('heroicon-o-tag')
                ->color('primary'),
        ];
    }
}
