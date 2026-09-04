<?php

namespace App\Filament\Widgets;

use App\CageStatus;
use App\Filament\Widgets\Concerns\HasDashboardPeriod;
use App\Models\Cage;
use App\Models\InboundOrder;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

/**
 * UI redesign Fase 3 (2026-09-02): pindahan dari grid kartu statis hasil
 * tulis tangan di inbound-overview.blade.php ke StatsOverviewWidget resmi
 * -- dapat sparkline chart & animasi masuk GRATIS dari Filament.
 *
 * Diganti dari "hari ini" + trend 7-hari tetap (`HasDailyTrend`) ke filter
 * periode (2026-09-04, "visualisasinya yang page page lain dibikin
 * sebagus yang di home dong") -- pola SAMA PERSIS dengan
 * OperationalOverviewWidget di Home: kartu yang angkanya punya dimensi
 * waktu (Inbound Order, Cage Dibuat, Berat Bersih) ikut periode yang
 * dipilih di InboundOverview::filtersForm(), dibandingkan ke periode
 * sebelumnya. "Cage Menunggu Putaway" & "Data Kurang Lengkap" TETAP
 * snapshot (posisi backlog SEKARANG, bukan sesuatu yang berubah tren per
 * hari secara berarti) -- sengaja TIDAK ikut filter, sama alasan dengan
 * "Total Cage Tersimpan"/"Okupansi" di Home.
 */
class InboundOverviewStatsWidget extends StatsOverviewWidget
{
    use HasDashboardPeriod;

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
     * @return array{inbound_order: array{current: int, previous: int}, cage_dibuat: array{current: int, previous: int}, cage_menunggu_putaway: int, berat_bersih: array{current: float, previous: float}, data_kurang_lengkap: int}
     */
    public function computeStats(): array
    {
        return [
            'inbound_order' => $this->countWithComparison(InboundOrder::query(), 'tanggal'),
            'cage_dibuat' => $this->countWithComparison(Cage::query(), 'tgl_masuk'),
            'cage_menunggu_putaway' => Cage::where('status', CageStatus::PENDING)->count(),
            'berat_bersih' => $this->sumWithComparison(Cage::query(), 'tgl_masuk', 'net_kg'),
            // Insight batch (2026-09-02): order yang masih AKTIF (belum
            // selesai) tapi belum ada container_no ATAU asn_no -- paperwork
            // kurang lengkap. Order yang sudah selesai TIDAK dihitung --
            // kalau sudah kelar prosesnya, kelengkapan datanya bukan lagi
            // hal yang perlu ditindaklanjuti hari ini. Snapshot backlog
            // SEKARANG, tidak ikut periode (bukan sesuatu yang "terjadi"
            // di tanggal tertentu -- statusnya berubah begitu diisi).
            'data_kurang_lengkap' => InboundOrder::query()
                ->where('status', '!=', 'selesai')
                ->where(fn ($q) => $q->whereNull('container_no')->orWhereNull('asn_no'))
                ->count(),
        ];
    }

    /**
     * Sparkline cuma dipasang kalau periodenya punya lebih dari satu
     * bucket -- sama alasan dengan OperationalOverviewWidget::sparkline().
     *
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
            Stat::make("Inbound Order {$suffix}", $stats['inbound_order']['current'])
                ->icon('heroicon-o-document-plus')
                ->chart($this->sparkline($this->bucketCounts(InboundOrder::query(), 'tanggal')))
                ->description($this->deltaDescription($stats['inbound_order']['current'], $stats['inbound_order']['previous']))
                ->descriptionIcon($this->deltaIcon($stats['inbound_order']['current'], $stats['inbound_order']['previous']))
                ->color('primary'),
            Stat::make("Cage Dibuat {$suffix}", $stats['cage_dibuat']['current'])
                ->icon('heroicon-o-archive-box-arrow-down')
                ->chart($this->sparkline($this->bucketCounts(Cage::query(), 'tgl_masuk')))
                ->description($this->deltaDescription($stats['cage_dibuat']['current'], $stats['cage_dibuat']['previous']))
                ->descriptionIcon($this->deltaIcon($stats['cage_dibuat']['current'], $stats['cage_dibuat']['previous']))
                ->color('success'),
            Stat::make('Cage Menunggu Putaway', $stats['cage_menunggu_putaway'])
                ->icon('heroicon-o-clock')
                ->description('Posisi saat ini')
                ->color('warning'),
            Stat::make("Berat Bersih {$suffix}", number_format($stats['berat_bersih']['current'], 2).' kg')
                ->icon('heroicon-o-scale')
                ->chart($this->sparkline($this->bucketSums(Cage::query(), 'tgl_masuk', 'net_kg')))
                ->description($this->deltaDescription($stats['berat_bersih']['current'], $stats['berat_bersih']['previous'], 'kg'))
                ->descriptionIcon($this->deltaIcon($stats['berat_bersih']['current'], $stats['berat_bersih']['previous']))
                ->color('info'),
            Stat::make('Data Kurang Lengkap', $stats['data_kurang_lengkap'])
                ->icon('heroicon-o-document-magnifying-glass')
                ->description('Container/ASN belum diisi')
                ->color($stats['data_kurang_lengkap'] > 0 ? 'warning' : 'success'),
        ];
    }
}
