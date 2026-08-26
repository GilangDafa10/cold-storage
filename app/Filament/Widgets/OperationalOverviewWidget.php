<?php

namespace App\Filament\Widgets;

use App\CageStatus;
use App\Filament\Pages\LaporanStockByLocation;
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
     * @return array{cage_tersimpan: int, okupansi_persen: float, inbound_hari_ini: int, outbound_hari_ini: int, mendekati_expiry: int}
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
        ];
    }

    protected function getStats(): array
    {
        $stats = $this->computeStats();

        return [
            Stat::make('Total Cage Tersimpan', $stats['cage_tersimpan']),
            Stat::make('Okupansi Keseluruhan', $stats['okupansi_persen'].'%'),
            Stat::make('Inbound Hari Ini', $stats['inbound_hari_ini']),
            Stat::make('Outbound Hari Ini', $stats['outbound_hari_ini']),
            Stat::make('Stock Mendekati Expiry', $stats['mendekati_expiry'])
                ->description('Dalam '.static::EXPIRY_WARNING_DAYS.' hari')
                ->color($stats['mendekati_expiry'] > 0 ? 'warning' : 'success'),
        ];
    }
}
