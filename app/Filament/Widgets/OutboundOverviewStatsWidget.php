<?php

namespace App\Filament\Widgets;

use App\Filament\Widgets\Concerns\HasDashboardPeriod;
use App\Models\OutboundOrder;
use App\Models\Pick;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

/**
 * UI redesign Fase 3 (2026-09-02): sama pola dengan
 * InboundOverviewStatsWidget -- pindahan dari grid kartu statis di
 * outbound-overview.blade.php.
 *
 * Diganti dari "hari ini" + trend 7-hari tetap (`HasDailyTrend`) ke
 * filter periode (2026-09-04, "visualisasinya yang page page lain
 * dibikin sebagus yang di home dong"): Outbound Order, Pick Selesai,
 * Berat Keluar ikut periode terpilih. Override rate/akurasi pick/rata-
 * rata durasi gate-out JUGA ikut discope ke pick yang `picked_at`-nya
 * jatuh di periode ini (dulu selalu ALL-TIME) -- supaya SELURUH widget
 * ini reaktif terhadap filter, bukan cuma sebagian kartunya, dan supaya
 * angkanya benar-benar menjawab "bagaimana performa pick DI PERIODE INI",
 * bukan campur rata-rata sepanjang umur aplikasi. "Pick Menunggu" TETAP
 * snapshot (backlog SEKARANG, `picked_at` belum terisi jadi tidak ada
 * tanggal buat di-scope ke periode manapun).
 */
class OutboundOverviewStatsWidget extends StatsOverviewWidget
{
    use HasDashboardPeriod;

    public static function canView(): bool
    {
        return auth()->user()?->role?->canAccessBackOffice() ?? false;
    }

    /**
     * @return array{outbound_order: array{current: int, previous: int}, picks_pending: int, picks_completed: array{current: int, previous: int}, berat_keluar: array{current: float, previous: float}, override_rate_persen: float, akurasi_pick_persen: ?float, avg_pick_ke_gateout_menit: ?float}
     */
    public function computeStats(): array
    {
        $period = $this->period();

        // Pick "dalam periode" = picked_at jatuh di rentang terpilih --
        // sama definisi tanggal yang dipakai countWithComparison/
        // sumWithComparison di bawah, cuma dipakai ulang di sini buat 3
        // metrik non-time-series (override rate, akurasi, durasi).
        $picksInPeriod = Pick::query()->whereBetween('picked_at', [$period->start(), $period->end()]);

        $totalPicks = (clone $picksInPeriod)->count();
        $overriddenPicks = (clone $picksInPeriod)->whereNotNull('alasan_override')->count();

        // Akurasi pick: dari pick DALAM PERIODE yang SUDAH discan
        // (dus_aktual terisi), berapa persen dus_aktual PERSIS SAMA
        // dengan dus_rencana.
        $scannedPicks = (clone $picksInPeriod)->whereNotNull('dus_aktual');
        $scannedCount = $scannedPicks->count();
        $exactMatchCount = (clone $scannedPicks)->whereColumn('dus_aktual', 'dus_rencana')->count();

        // Rata-rata durasi pick -> gate-out, dibatasi pick DALAM PERIODE
        // yang PUNYA keduanya (picked_at & gateout_at) -- dihitung mentah
        // di PHP (bukan SQL date-diff), sama prinsip dengan trait
        // HasDashboardPeriod/HasDailyTrend.
        $completedDurations = (clone $picksInPeriod)
            ->whereNotNull('gateout_at')
            ->get(['picked_at', 'gateout_at'])
            ->map(fn (Pick $pick) => $pick->picked_at->diffInMinutes($pick->gateout_at));

        return [
            'outbound_order' => $this->countWithComparison(OutboundOrder::query(), 'tanggal'),
            'picks_pending' => Pick::whereNull('picked_at')->count(),
            'picks_completed' => $this->countWithComparison(Pick::query()->whereNotNull('picked_at'), 'picked_at'),
            'berat_keluar' => $this->sumWithComparison(Pick::query(), 'picked_at', 'net_kg_keluar'),
            'override_rate_persen' => $totalPicks > 0 ? round(($overriddenPicks / $totalPicks) * 100, 1) : 0.0,
            'akurasi_pick_persen' => $scannedCount > 0 ? round(($exactMatchCount / $scannedCount) * 100, 1) : null,
            'avg_pick_ke_gateout_menit' => $completedDurations->isNotEmpty() ? round($completedDurations->avg(), 0) : null,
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
            // -- badge ikon berwarna otomatis ikut Stat::color() lewat
            // override resources/views/vendor/filament-widgets/
            // stats-overview-widget/stat.blade.php.
            Stat::make("Outbound Order {$suffix}", $stats['outbound_order']['current'])
                ->icon('heroicon-o-truck')
                ->chart($this->sparkline($this->bucketCounts(OutboundOrder::query(), 'tanggal')))
                ->description($this->deltaDescription($stats['outbound_order']['current'], $stats['outbound_order']['previous']))
                ->descriptionIcon($this->deltaIcon($stats['outbound_order']['current'], $stats['outbound_order']['previous']))
                ->color('primary'),
            Stat::make('Pick Menunggu', $stats['picks_pending'])
                ->icon('heroicon-o-clipboard-document-list')
                ->description('Posisi saat ini')
                ->color('warning'),
            Stat::make("Pick Selesai {$suffix}", $stats['picks_completed']['current'])
                ->icon('heroicon-o-check-circle')
                ->chart($this->sparkline($this->bucketCounts(Pick::query()->whereNotNull('picked_at'), 'picked_at')))
                ->description($this->deltaDescription($stats['picks_completed']['current'], $stats['picks_completed']['previous']))
                ->descriptionIcon($this->deltaIcon($stats['picks_completed']['current'], $stats['picks_completed']['previous']))
                ->color('success'),
            Stat::make("Berat Keluar {$suffix}", number_format($stats['berat_keluar']['current'], 2).' kg')
                ->icon('heroicon-o-scale')
                ->chart($this->sparkline($this->bucketSums(Pick::query(), 'picked_at', 'net_kg_keluar')))
                ->description($this->deltaDescription($stats['berat_keluar']['current'], $stats['berat_keluar']['previous'], 'kg'))
                ->descriptionIcon($this->deltaIcon($stats['berat_keluar']['current'], $stats['berat_keluar']['previous']))
                ->color('success'),
            Stat::make("Override Rate FIFO {$suffix}", $stats['override_rate_persen'].'%')
                ->icon('heroicon-o-arrow-path')
                ->description('Pick yang cage-nya diganti manual')
                ->color($stats['override_rate_persen'] > 20 ? 'warning' : 'gray'),
            Stat::make("Akurasi Pick {$suffix}", $stats['akurasi_pick_persen'] !== null ? $stats['akurasi_pick_persen'].'%' : '—')
                ->icon('heroicon-o-adjustments-horizontal')
                ->description('Dus aktual = dus rencana')
                ->color($stats['akurasi_pick_persen'] !== null && $stats['akurasi_pick_persen'] < 90 ? 'warning' : 'gray'),
            Stat::make("Rata-rata Pick → Gate-Out {$suffix}", $stats['avg_pick_ke_gateout_menit'] !== null ? $stats['avg_pick_ke_gateout_menit'].' menit' : '—')
                ->icon('heroicon-o-clock'),
        ];
    }
}
