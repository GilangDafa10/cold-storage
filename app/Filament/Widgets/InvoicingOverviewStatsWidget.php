<?php

namespace App\Filament\Widgets;

use App\Models\Invoice;
use App\Models\RateCard;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

/**
 * UI redesign Fase 3 (2026-09-02): pindahan dari grid kartu statis di
 * invoicing-overview.blade.php. TIDAK dikasih sparkline chart -- 4 angka
 * ini (bulan ini/draft/terbit/lunas) itu status TERKINI per invoice yang
 * ada, bukan sesuatu yang polanya harian (invoice dibuat per periode
 * billing, bukan tiap hari), sparkline harian di sini akan menyesatkan
 * (kebanyakan hari 0, tidak informatif). Breakdown status yang lebih
 * pas untuk chart ada di InvoiceStatusChartWidget (doughnut) sebelah
 * widget ini, bukan sparkline per stat.
 */
class InvoicingOverviewStatsWidget extends StatsOverviewWidget
{
    public static function canView(): bool
    {
        return auth()->user()?->role?->canAccessBackOffice() ?? false;
    }

    /**
     * @return array{invoices_this_month: int, draft: int, terbit: int, lunas: int, outstanding: float, total_rate_cards: int}
     */
    public function computeStats(): array
    {
        return [
            'invoices_this_month' => Invoice::whereMonth('created_at', now()->month)->whereYear('created_at', now()->year)->count(),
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

    protected function getStats(): array
    {
        $stats = $this->computeStats();

        return [
            // Icon (2026-09-03, "halaman lain dibuat eye catching juga")
            // -- lihat catatan sama di OutboundOverviewStatsWidget.
            Stat::make('Invoice Bulan Ini', $stats['invoices_this_month'])
                ->icon('heroicon-o-document-text')
                ->color('primary'),
            Stat::make('Draft', $stats['draft'])
                ->icon('heroicon-o-document')
                ->color('gray'),
            Stat::make('Terbit', $stats['terbit'])
                ->icon('heroicon-o-paper-airplane')
                ->color('warning'),
            Stat::make('Lunas', $stats['lunas'])
                ->icon('heroicon-o-document-check')
                ->color('success'),
            Stat::make('Piutang Belum Lunas', 'Rp '.number_format($stats['outstanding'], 0, ',', '.'))
                ->icon('heroicon-o-document-currency-dollar')
                ->color($stats['outstanding'] > 0 ? 'warning' : 'success'),
            Stat::make('Tarif Aktif', $stats['total_rate_cards'])
                ->icon('heroicon-o-tag')
                ->color('primary'),
        ];
    }
}
