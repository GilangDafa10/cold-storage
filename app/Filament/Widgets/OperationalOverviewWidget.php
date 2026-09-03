<?php

namespace App\Filament\Widgets;

use App\CageStatus;
use App\Filament\Pages\LaporanStockByLocation;
use App\Filament\Widgets\Concerns\HasDailyTrend;
use App\Models\Cage;
use App\Models\InboundOrder;
use App\Models\Location;
use App\Models\OutboundOrder;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

/**
 * Dashboard (screen 2, prd.md §5.5 baris "Dashboard"): "Total cage
 * tersimpan, total berat per customer, okupansi (%), inbound & outbound
 * hari ini, stock mendekati expiry". "Total berat per customer" ada di
 * StockByCustomerWidget (tabel) di sebelah widget ini, bukan di kartu.
 *
 * Item ini "Bersama" per AGENTS-developer-A.md §4 ("Layar ... Dashboard
 * ... dikerjakan bersama"), jadi "Outbound Hari Ini" query read-only ke
 * tabel `outbound_orders` milik Developer B -- tidak menyentuh/mengubah
 * model atau service sisi B, cuma menghitung.
 */
class OperationalOverviewWidget extends StatsOverviewWidget
{
    use HasDailyTrend;

    protected static ?int $sort = -2;

    /**
     * Sama seperti LaporanStockByLocation/LaporanOkupansi -- layar back
     * office, bukan untuk Forklift Driver/Gate Security yang dibatasi
     * "HANYA" ke layar scan mereka (prd.md §4).
     */
    public static function canView(): bool
    {
        return auth()->user()?->role?->canAccessBackOffice() ?? false;
    }

    /**
     * Ambang batas "mendekati expiry" tidak disebutkan angka pastinya di
     * prd.md §5.5 -- 7 hari dipilih sebagai default masuk akal untuk cold
     * storage (barang beku, bukan barang kering yang bisa ditoleransi
     * lebih lama). Kalau pemilik mau angka lain, ubah di sini saja.
     */
    protected const EXPIRY_WARNING_DAYS = 7;

    /**
     * Angka mentah dipisah dari `getStats()` (yang membungkusnya jadi
     * `Stat` untuk dirender) supaya bisa dites langsung tanpa harus
     * scraping HTML hasil render Livewire.
     *
     * @return array{cage_tersimpan: int, okupansi_persen: float, inbound_hari_ini: int, outbound_hari_ini: int, mendekati_expiry: int, inbound_kemarin: int, outbound_kemarin: int}
     */
    public function computeStats(): array
    {
        return [
            'cage_tersimpan' => LaporanStockByLocation::reportQuery()->count(),
            'okupansi_persen' => Location::occupancySummary()['persen'],
            'inbound_hari_ini' => InboundOrder::whereDate('tanggal', today())->count(),
            'outbound_hari_ini' => OutboundOrder::whereDate('tanggal', today())->count(),
            'mendekati_expiry' => Cage::whereIn('status', [CageStatus::STORED, CageStatus::PARTIAL, CageStatus::PICKED])
                ->whereNotNull('expiry_date')
                ->whereBetween('expiry_date', [today(), today()->addDays(static::EXPIRY_WARNING_DAYS)])
                ->count(),
            // Insight batch (2026-09-02): pembanding "vs kemarin" -- angka
            // hari-ini sendirian tidak ada konteks (12 itu bagus atau
            // jelek?). Sengaja dibandingkan ke KEMARIN (bukan rata-rata
            // minggu lalu dkk) -- perbandingan paling sederhana yang tidak
            // butuh asumsi musiman tambahan.
            'inbound_kemarin' => InboundOrder::whereDate('tanggal', today()->subDay())->count(),
            'outbound_kemarin' => OutboundOrder::whereDate('tanggal', today()->subDay())->count(),
        ];
    }

    /**
     * "+3 dari kemarin" / "-2 dari kemarin" / "sama dengan kemarin" --
     * dipisah dari getStats() supaya gampang dites tanpa parsing teks
     * Stat yang sudah jadi.
     */
    protected function deltaDescription(int $today, int $yesterday): string
    {
        $delta = $today - $yesterday;

        return match (true) {
            $delta > 0 => "+{$delta} dari kemarin",
            $delta < 0 => "{$delta} dari kemarin",
            default => 'sama dengan kemarin',
        };
    }

    protected function getStats(): array
    {
        $stats = $this->computeStats();

        return [
            // UI redesign Fase 3 (2026-09-02): "Total Cage Tersimpan",
            // "Okupansi Keseluruhan", "Stock Mendekati Expiry" SENGAJA
            // tidak dikasih sparkline -- itu snapshot status SEKARANG,
            // bukan tren yang nyambung hari ke hari (okupansi/expiry
            // tidak ada histori harian tersimpan, cage tersimpan naik-
            // turun tergantung putaway/pick, bukan tren linier). Hanya
            // Inbound & Outbound Hari Ini yang dikasih chart -- itu
            // benar-benar hitungan per hari (7 hari terakhir), histori
            // nyata dari `tanggal` di masing-masing tabel order.
            //
            // Icon + ->color() (2026-09-03, "home dibagusin lagi"):
            // sebelumnya "Total Cage Tersimpan"/"Okupansi Keseluruhan"
            // tidak punya icon maupun warna sama sekali (default abu-abu
            // polos) -- ditambah 'primary' (bukan warna semantik/ambang
            // batas baru yang dikarang, cuma aksen visual netral) supaya
            // konsisten dengan kartu lain yang sudah berwarna. Icon lewat
            // override resources/views/vendor/filament-widgets/
            // stats-overview-widget/stat.blade.php (badge kotak
            // berwarna, ikut ->color() di sini otomatis).
            Stat::make('Total Cage Tersimpan', $stats['cage_tersimpan'])
                ->icon('heroicon-o-archive-box')
                ->color('primary'),
            Stat::make('Okupansi Keseluruhan', $stats['okupansi_persen'].'%')
                ->icon('heroicon-o-chart-pie')
                ->color('primary'),
            Stat::make('Inbound Hari Ini', $stats['inbound_hari_ini'])
                ->icon('heroicon-o-arrow-down-tray')
                ->chart($this->dailyCountTrend(InboundOrder::query(), 'tanggal'))
                ->description($this->deltaDescription($stats['inbound_hari_ini'], $stats['inbound_kemarin']))
                ->color('primary'),
            Stat::make('Outbound Hari Ini', $stats['outbound_hari_ini'])
                ->icon('heroicon-o-arrow-up-tray')
                ->chart($this->dailyCountTrend(OutboundOrder::query(), 'tanggal'))
                ->description($this->deltaDescription($stats['outbound_hari_ini'], $stats['outbound_kemarin']))
                ->color('success'),
            Stat::make('Stock Mendekati Expiry', $stats['mendekati_expiry'])
                ->icon('heroicon-o-exclamation-triangle')
                ->description('Dalam '.static::EXPIRY_WARNING_DAYS.' hari')
                ->color($stats['mendekati_expiry'] > 0 ? 'warning' : 'success'),
        ];
    }
}
