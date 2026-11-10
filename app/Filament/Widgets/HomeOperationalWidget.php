<?php

namespace App\Filament\Widgets;

use App\Filament\Pages\LaporanOkupansi;
use App\Filament\Pages\OutboundWork;
use App\Filament\Pages\ScanPutaway;
use App\Services\HomeSummaryService;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

class HomeOperationalWidget extends StatsOverviewWidget
{
    protected static bool $isLazy = false;

    protected static ?string $pollingInterval = '60s';

    public static function canView(): bool
    {
        return auth()->user()?->role?->canAccessBackOffice() ?? false;
    }

    public function computeStats(): array
    {
        abort_unless(static::canView(), 403);

        return app(HomeSummaryService::class)->snapshot();
    }

    protected function getStats(): array
    {
        $stats = $this->computeStats();

        return [
            Stat::make('Menunggu peletakan', $stats['waiting_putaway'])->icon('heroicon-o-archive-box-arrow-down')
                ->description('Cage baru dan sisa yang perlu dikembalikan')->url(ScanPutaway::getUrl())->color('primary'),
            Stat::make('Menunggu pemuatan', $stats['waiting_loading'])->icon('heroicon-o-truck')
                ->description('Tugas outbound yang belum selesai dimuat')->url(OutboundWork::getUrl())->color('warning'),
            Stat::make('Peringatan operasional', $stats['warnings'])->icon('heroicon-o-exclamation-triangle')
                ->description($stats['warning_cages'].' cage: expiry/SKU · '.$stats['late_exits'].' terlambat keluar')
                ->url('#home-warnings')->color($stats['warnings'] ? 'danger' : 'success'),
            Stat::make('Okupansi gudang', $stats['occupancy'].'%')->icon('heroicon-o-chart-pie')
                ->description('Kapasitas terpakai saat ini')->extraAttributes(['data-occupancy' => $stats['occupancy']])
                ->url(LaporanOkupansi::getUrl())->color('primary'),
        ];
    }
}
