<?php

namespace App\Filament\Widgets;

use App\CageStatus;
use App\Models\Cage;
use App\Models\Location;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

/**
 * UI redesign Fase 3 (2026-09-02): pindahan dari grid kartu statis di
 * putaway-overview.blade.php. TIDAK ada sparkline di sini -- keempat
 * angka ini snapshot status SEKARANG (berapa cage nunggu/tersimpan,
 * berapa lokasi kosong/penuh), bukan sesuatu yang polanya harian.
 * Breakdown okupansi (kosong/sebagian/penuh) yang lebih pas untuk chart
 * ada di OccupancyChartWidget (doughnut) sebelah widget ini.
 */
class PutawayOverviewStatsWidget extends StatsOverviewWidget
{
    public static function canView(): bool
    {
        return auth()->user()?->role?->canAccessBackOffice() ?? false;
    }

    /**
     * @return array{cages_pending_putaway: int, cages_stored: int, empty_locations: int, full_locations: int, occupancy_percentage: float}
     */
    public function computeStats(): array
    {
        $summary = Location::occupancySummary();

        return [
            'cages_pending_putaway' => Cage::where('status', CageStatus::PENDING)->count(),
            'cages_stored' => Cage::where('status', CageStatus::STORED)->count(),
            'empty_locations' => $summary['kosong'],
            'full_locations' => $summary['penuh'],
            'occupancy_percentage' => $summary['persen'],
        ];
    }

    protected function getStats(): array
    {
        $stats = $this->computeStats();

        return [
            // Icon (2026-09-03, "halaman lain dibuat eye catching juga")
            // -- lihat catatan sama di OutboundOverviewStatsWidget.
            Stat::make('Cage Menunggu Putaway', $stats['cages_pending_putaway'])
                ->icon('heroicon-o-clock')
                ->color('warning'),
            Stat::make('Cage Sudah STORED', $stats['cages_stored'])
                ->icon('heroicon-o-check-circle')
                ->color('success'),
            Stat::make('Lokasi Kosong', $stats['empty_locations'])
                ->icon('heroicon-o-inbox')
                ->color('gray'),
            Stat::make('Lokasi Penuh', $stats['full_locations'])
                ->icon('heroicon-o-archive-box-x-mark')
                ->color('gray'),
            Stat::make('Okupansi Keseluruhan', $stats['occupancy_percentage'].'%')
                ->icon('heroicon-o-chart-pie')
                ->color('primary'),
        ];
    }
}
