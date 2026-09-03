<?php

namespace App\Filament\Widgets;

use App\CageStatus;
use App\Filament\Widgets\Concerns\HasDailyTrend;
use App\Models\Cage;
use App\Models\InboundOrder;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

/**
 * UI redesign Fase 3 (2026-09-02): pindahan dari grid kartu statis hasil
 * tulis tangan di inbound-overview.blade.php ke StatsOverviewWidget resmi
 * -- dapat sparkline chart & animasi masuk GRATIS dari Filament (Chart.js
 * bawaan, lazy-loaded), tanpa nulis JS/library chart sendiri.
 *
 * Sparkline HANYA dipasang di angka yang punya histori harian nyata
 * (Inbound Order & Cage dibuat, per hari 7 hari terakhir) -- "Cage
 * Menunggu Putaway" & "Berat Bersih Hari Ini" TIDAK dikasih chart karena
 * itu snapshot status SEKARANG / angka satu-hari, bukan tren yang
 * nyambung hari ke hari -- daripada bikin chart yang menyesatkan,
 * sengaja dikosongkan.
 */
class InboundOverviewStatsWidget extends StatsOverviewWidget
{
    use HasDailyTrend;

    /**
     * Sama seperti InboundOverview page-nya sendiri -- layar back office,
     * bukan untuk Forklift Driver/Gate Security (prd.md §4).
     */
    public static function canView(): bool
    {
        return auth()->user()?->role?->canAccessBackOffice() ?? false;
    }

    /**
     * Angka mentah + trend dipisah dari `getStats()` (yang membungkusnya
     * jadi `Stat` untuk dirender) supaya bisa dites langsung tanpa harus
     * scraping HTML hasil render Livewire -- pola sama dengan
     * OperationalOverviewWidget::computeStats().
     *
     * @return array{inbound_order_hari_ini: int, inbound_order_trend: array<int, int>, cage_dibuat_hari_ini: int, cage_dibuat_trend: array<int, int>, cage_menunggu_putaway: int, berat_bersih_hari_ini: float, data_kurang_lengkap: int}
     */
    public function computeStats(): array
    {
        $today = now()->toDateString();

        return [
            'inbound_order_hari_ini' => InboundOrder::whereDate('tanggal', $today)->count(),
            'inbound_order_trend' => $this->dailyCountTrend(InboundOrder::query(), 'tanggal'),
            'cage_dibuat_hari_ini' => Cage::whereDate('tgl_masuk', $today)->count(),
            'cage_dibuat_trend' => $this->dailyCountTrend(Cage::query(), 'tgl_masuk'),
            'cage_menunggu_putaway' => Cage::where('status', CageStatus::PENDING)->count(),
            'berat_bersih_hari_ini' => (float) Cage::whereDate('tgl_masuk', $today)->sum('net_kg'),
            // Insight batch (2026-09-02): order yang masih AKTIF (belum
            // selesai) tapi belum ada container_no ATAU asn_no -- paperwork
            // kurang lengkap. Order yang sudah selesai TIDAK dihitung --
            // kalau sudah kelar prosesnya, kelengkapan datanya bukan lagi
            // hal yang perlu ditindaklanjuti hari ini.
            'data_kurang_lengkap' => InboundOrder::query()
                ->where('status', '!=', 'selesai')
                ->where(fn ($q) => $q->whereNull('container_no')->orWhereNull('asn_no'))
                ->count(),
        ];
    }

    protected function getStats(): array
    {
        $stats = $this->computeStats();

        return [
            // Icon (2026-09-03, "halaman lain dibuat eye catching juga")
            // -- lihat catatan sama di OutboundOverviewStatsWidget.
            Stat::make('Inbound Order Hari Ini', $stats['inbound_order_hari_ini'])
                ->icon('heroicon-o-document-plus')
                ->chart($stats['inbound_order_trend'])
                ->color('primary'),
            Stat::make('Cage Dibuat Hari Ini', $stats['cage_dibuat_hari_ini'])
                ->icon('heroicon-o-archive-box-arrow-down')
                ->chart($stats['cage_dibuat_trend'])
                ->color('success'),
            Stat::make('Cage Menunggu Putaway', $stats['cage_menunggu_putaway'])
                ->icon('heroicon-o-clock')
                ->color('warning'),
            Stat::make('Berat Bersih Hari Ini', number_format($stats['berat_bersih_hari_ini'], 2).' kg')
                ->icon('heroicon-o-scale'),
            Stat::make('Data Kurang Lengkap', $stats['data_kurang_lengkap'])
                ->icon('heroicon-o-document-magnifying-glass')
                ->description('Container/ASN belum diisi')
                ->color($stats['data_kurang_lengkap'] > 0 ? 'warning' : 'success'),
        ];
    }
}
