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
     * @return array{outbound_order_hari_ini: int, outbound_order_trend: array<int, int>, picks_pending: int, picks_completed: int, picks_completed_trend: array<int, int>, berat_keluar_hari_ini: float, override_rate_persen: float, akurasi_pick_persen: ?float, avg_pick_ke_gateout_menit: ?float}
     */
    public function computeStats(): array
    {
        $today = now()->toDateString();

        $totalPicks = Pick::count();
        $overriddenPicks = Pick::whereNotNull('alasan_override')->count();

        // Akurasi pick: dari pick yang SUDAH discan (dus_aktual terisi),
        // berapa persen dus_aktual PERSIS SAMA dengan dus_rencana. Pick
        // yang belum discan tidak dihitung (belum ada apa-apa buat
        // dibandingkan).
        $scannedPicks = Pick::whereNotNull('dus_aktual');
        $scannedCount = $scannedPicks->count();
        $exactMatchCount = (clone $scannedPicks)->whereColumn('dus_aktual', 'dus_rencana')->count();

        // Rata-rata durasi pick -> gate-out: cuma pick yang PUNYA
        // keduanya (picked_at & gateout_at) -- diambil mentah lalu
        // dihitung di PHP (bukan SQL date-diff mentah) supaya portable
        // SQLite/Postgres, sama prinsip dengan HasDailyTrend.
        $completedDurations = Pick::query()
            ->whereNotNull('picked_at')
            ->whereNotNull('gateout_at')
            ->get(['picked_at', 'gateout_at'])
            ->map(fn (Pick $pick) => $pick->picked_at->diffInMinutes($pick->gateout_at));

        return [
            'outbound_order_hari_ini' => OutboundOrder::whereDate('tanggal', $today)->count(),
            'outbound_order_trend' => $this->dailyCountTrend(OutboundOrder::query(), 'tanggal'),
            'picks_pending' => Pick::whereNull('picked_at')->count(),
            'picks_completed' => Pick::whereNotNull('picked_at')->count(),
            'picks_completed_trend' => $this->dailyCountTrend(Pick::query()->whereNotNull('picked_at'), 'picked_at'),
            'berat_keluar_hari_ini' => (float) Pick::whereDate('picked_at', $today)->sum('net_kg_keluar'),
            // Insight batch (2026-09-02): 3 metrik baru, semuanya dari
            // kolom yang SUDAH ada & sudah terisi sejak fitur override/
            // gate-out dibuat, cuma belum pernah diagregasi jadi angka.
            'override_rate_persen' => $totalPicks > 0 ? round(($overriddenPicks / $totalPicks) * 100, 1) : 0.0,
            'akurasi_pick_persen' => $scannedCount > 0 ? round(($exactMatchCount / $scannedCount) * 100, 1) : null,
            'avg_pick_ke_gateout_menit' => $completedDurations->isNotEmpty() ? round($completedDurations->avg(), 0) : null,
        ];
    }

    protected function getStats(): array
    {
        $stats = $this->computeStats();

        return [
            // Icon (2026-09-03, "halaman lain dibuat eye catching juga")
            // -- badge ikon berwarna otomatis ikut Stat::color() lewat
            // override resources/views/vendor/filament-widgets/
            // stats-overview-widget/stat.blade.php (sudah dipasang untuk
            // Dashboard, di sini tinggal nambah ->icon() konsisten).
            Stat::make('Outbound Order Hari Ini', $stats['outbound_order_hari_ini'])
                ->icon('heroicon-o-truck')
                ->chart($stats['outbound_order_trend'])
                ->color('primary'),
            Stat::make('Pick Menunggu', $stats['picks_pending'])
                ->icon('heroicon-o-clipboard-document-list')
                ->color('warning'),
            Stat::make('Pick Selesai', $stats['picks_completed'])
                ->icon('heroicon-o-check-circle')
                ->chart($stats['picks_completed_trend'])
                ->color('success'),
            Stat::make('Berat Keluar Hari Ini', number_format($stats['berat_keluar_hari_ini'], 2).' kg')
                ->icon('heroicon-o-scale'),
            Stat::make('Override Rate FIFO', $stats['override_rate_persen'].'%')
                ->icon('heroicon-o-arrow-path')
                ->description('Pick yang cage-nya diganti manual')
                ->color($stats['override_rate_persen'] > 20 ? 'warning' : 'gray'),
            Stat::make('Akurasi Pick', $stats['akurasi_pick_persen'] !== null ? $stats['akurasi_pick_persen'].'%' : '—')
                ->icon('heroicon-o-adjustments-horizontal')
                ->description('Dus aktual = dus rencana')
                ->color($stats['akurasi_pick_persen'] !== null && $stats['akurasi_pick_persen'] < 90 ? 'warning' : 'gray'),
            Stat::make('Rata-rata Pick → Gate-Out', $stats['avg_pick_ke_gateout_menit'] !== null ? $stats['avg_pick_ke_gateout_menit'].' menit' : '—')
                ->icon('heroicon-o-clock'),
        ];
    }
}
