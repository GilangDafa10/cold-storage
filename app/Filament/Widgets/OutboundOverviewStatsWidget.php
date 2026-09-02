<?php

namespace App\Filament\Widgets;

use App\Filament\Widgets\Concerns\HasDailyTrend;
use App\Models\OutboundOrder;
use App\Models\Pick;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

/**
 * UI redesign Fase 3 (2026-09-02): sama pola dengan
 * InboundOverviewStatsWidget -- pindahan dari grid kartu statis di
 * outbound-overview.blade.php. Sparkline dipasang di Outbound Order &
 * Pick Selesai (histori harian nyata); "Pick Menunggu" TIDAK dikasih
 * chart (snapshot status sekarang, bukan tren).
 */
class OutboundOverviewStatsWidget extends StatsOverviewWidget
{
    use HasDailyTrend;

    public static function canView(): bool
    {
        return auth()->user()?->role?->canAccessBackOffice() ?? false;
    }

    /**
     * @return array{outbound_order_hari_ini: int, outbound_order_trend: array<int, int>, picks_pending: int, picks_completed: int, picks_completed_trend: array<int, int>, berat_keluar_hari_ini: float}
     */
    public function computeStats(): array
    {
        $today = now()->toDateString();

        return [
            'outbound_order_hari_ini' => OutboundOrder::whereDate('tanggal', $today)->count(),
            'outbound_order_trend' => $this->dailyCountTrend(OutboundOrder::query(), 'tanggal'),
            'picks_pending' => Pick::whereNull('picked_at')->count(),
            'picks_completed' => Pick::whereNotNull('picked_at')->count(),
            'picks_completed_trend' => $this->dailyCountTrend(Pick::query()->whereNotNull('picked_at'), 'picked_at'),
            'berat_keluar_hari_ini' => (float) Pick::whereDate('picked_at', $today)->sum('net_kg_keluar'),
        ];
    }

    protected function getStats(): array
    {
        $stats = $this->computeStats();

        return [
            Stat::make('Outbound Order Hari Ini', $stats['outbound_order_hari_ini'])
                ->chart($stats['outbound_order_trend'])
                ->color('primary'),
            Stat::make('Pick Menunggu', $stats['picks_pending'])
                ->color('warning'),
            Stat::make('Pick Selesai', $stats['picks_completed'])
                ->chart($stats['picks_completed_trend'])
                ->color('success'),
            Stat::make('Berat Keluar Hari Ini', number_format($stats['berat_keluar_hari_ini'], 2).' kg'),
        ];
    }
}
