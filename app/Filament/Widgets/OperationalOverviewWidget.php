<?php

namespace App\Filament\Widgets;

use App\CageStatus;
use App\Filament\Pages\LaporanStockByLocation;
use App\Filament\Widgets\Concerns\HasDashboardPeriod;
use App\Models\Cage;
use App\Models\InboundOrder;
use App\Models\Location;
use App\Models\OutboundOrder;
use App\Models\Pick;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

/**
 * Dashboard (screen 2, prd.md §5.5 baris "Dashboard"): "Total cage
 * tersimpan, total berat per customer, okupansi (%), inbound & outbound
 * hari ini, stock mendekati expiry". "Total berat per customer" ada di
 * StockByCustomerWidget (tabel) di sebelah widget ini, bukan di kartu.
 *
 * Item ini "Bersama" per AGENTS-developer-A.md §4 ("Layar ... Dashboard
 * ... dikerjakan bersama"), jadi angka sisi Outbound (outbound_orders,
 * picks) di sini query READ-ONLY ke tabel milik Developer B -- tidak
 * menyentuh/mengubah model atau service sisi B, cuma menghitung.
 *
 * Periode bisa diganti user (2026-09-04): "hari ini" di prd.md bukan
 * lagi satu-satunya rentang -- lihat App\DashboardPeriod & trait
 * HasDashboardPeriod. Kartu yang ANGKANYA IKUT PERIODE (Inbound,
 * Outbound, Berat Masuk, Berat Keluar) labelnya ikut berubah ("Inbound
 * 7 Hari"), sedangkan kartu yang memang SNAPSHOT SEKARANG (cage
 * tersimpan, okupansi, mendekati expiry) SENGAJA tidak ikut periode --
 * tidak ada histori harian okupansi/stok tersimpan di skema, jadi
 * "okupansi 30 hari" tidak punya arti yang bisa dihitung jujur.
 * Deskripsi "saat ini" ditambahkan di kartu-kartu itu supaya bedanya
 * jelas di layar, bukan cuma di komentar ini.
 */
class OperationalOverviewWidget extends StatsOverviewWidget
{
    // 2026-09-23: lazy-loading Filament DIMATIKAN untuk widget ini --
    // ditemukan bug nyata di production: begitu user scroll Dashboard,
    // browser kirim panggilan resume (__lazyLoad) yang gagal dengan
    // "Public method [__lazyLoad] not found" (Livewire\Exceptions\
    // MethodNotFoundException), bikin notifikasi error 500. Diverifikasi
    // BUKAN bug di kode widget ini sendiri (diuji terisolasi lewat
    // Livewire::test(), __lazyLoad jalan normal) -- indikasi kuat isu
    // timing/race Livewire 3.8.5 + Filament 3.3.54 saat beberapa widget
    // lazy resume hampir bersamaan di satu halaman. Data widget Dashboard
    // di app ini kecil (skala demo, puluhan baris per query), jadi
    // manfaat lazy-loading (defer render sampai ke-scroll) minim
    // dibanding risiko error yang ditimbulkannya -- dimatikan di semua
    // widget Dashboard, bukan coba tambal race condition di kode vendor.
    protected static bool $isLazy = false;

    protected static ?string $pollingInterval = '60s';

    use HasDashboardPeriod;

    protected static ?int $sort = -3;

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
     * @return array{cage_tersimpan: int, okupansi_persen: float, mendekati_expiry: int, inbound: array{current: int, previous: int}, outbound: array{current: int, previous: int}, berat_masuk: array{current: float, previous: float}, berat_keluar: array{current: float, previous: float}}
     */
    public function computeStats(): array
    {
        return [
            'cage_tersimpan' => LaporanStockByLocation::reportQuery()->count(),
            'okupansi_persen' => Location::occupancySummary()['persen'],
            'mendekati_expiry' => Cage::whereIn('status', [CageStatus::STORED, CageStatus::PARTIAL, CageStatus::PICKED])
                ->whereNotNull('expiry_date')
                ->whereBetween('expiry_date', [today(), today()->addDays(static::EXPIRY_WARNING_DAYS)])
                ->count(),
            'sudah_expired' => Cage::expiredStock()->count(),
            // Pembanding "periode sebelumnya" (dulu selalu "vs kemarin"):
            // angka sendirian tidak ada konteks (12 itu bagus atau jelek?).
            // Pembandingnya ikut panjang periode yang dipilih -- 7 hari
            // dibandingkan ke 7 hari sebelumnya, bukan ke kemarin.
            'inbound' => $this->countWithComparison(InboundOrder::query(), 'tanggal'),
            'outbound' => $this->countWithComparison(OutboundOrder::query(), 'tanggal'),
            // Berat masuk = riwayat IN per siklus cage pada periode ini.
            // Saldo cage berubah saat partial pick. Berat keluar = net_kg_keluar dari
            // picks -- definisi yang SAMA PERSIS dengan "Berat Keluar
            // Hari Ini" di OutboundOverviewStatsWidget, bukan definisi
            // kedua yang beda sendiri.
            'berat_masuk' => $this->sumWithComparison(Cage::query(), 'tgl_masuk', Cage::inboundNetKgExpression()),
            'berat_keluar' => $this->sumWithComparison(Pick::query(), 'picked_at', 'net_kg_keluar'),
        ];
    }

    /**
     * Sparkline cuma dipasang kalau periodenya punya lebih dari satu
     * bucket -- chart dengan SATU titik ("Hari Ini") tidak menggambarkan
     * tren apa pun, cuma titik kecil menggantung di dasar kartu.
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
        $period = $this->period();
        $suffix = $period->label();

        return [
            Stat::make('Total Cage Tersimpan', $stats['cage_tersimpan'])
                ->icon('heroicon-o-archive-box')
                ->description('Posisi saat ini')
                ->color('primary'),

            Stat::make('Okupansi Keseluruhan', $stats['okupansi_persen'].'%')
                ->extraAttributes(['data-occupancy' => $stats['okupansi_persen']])
                ->icon('heroicon-o-chart-pie')
                ->description('Posisi saat ini')
                ->color('primary'),

            Stat::make("Inbound {$suffix}", $stats['inbound']['current'])
                ->icon('heroicon-o-arrow-down-tray')
                ->chart($this->sparkline($this->bucketCounts(InboundOrder::query(), 'tanggal')))
                ->description($this->deltaDescription($stats['inbound']['current'], $stats['inbound']['previous']))
                ->descriptionIcon($this->deltaIcon($stats['inbound']['current'], $stats['inbound']['previous']))
                ->color('primary'),

            Stat::make("Outbound {$suffix}", $stats['outbound']['current'])
                ->icon('heroicon-o-arrow-up-tray')
                ->chart($this->sparkline($this->bucketCounts(OutboundOrder::query(), 'tanggal')))
                ->description($this->deltaDescription($stats['outbound']['current'], $stats['outbound']['previous']))
                ->descriptionIcon($this->deltaIcon($stats['outbound']['current'], $stats['outbound']['previous']))
                ->color('success'),

            Stat::make("Berat Masuk {$suffix}", number_format($stats['berat_masuk']['current'], 2).' kg')
                ->icon('heroicon-o-scale')
                ->chart($this->sparkline($this->bucketSums(Cage::query()->select('tgl_masuk')->withInboundWeight(), 'tgl_masuk', 'inbound_net_kg')))
                ->description($this->deltaDescription($stats['berat_masuk']['current'], $stats['berat_masuk']['previous'], 'kg'))
                ->descriptionIcon($this->deltaIcon($stats['berat_masuk']['current'], $stats['berat_masuk']['previous']))
                ->color('info'),

            Stat::make("Berat Keluar {$suffix}", number_format($stats['berat_keluar']['current'], 2).' kg')
                ->icon('heroicon-o-truck')
                ->chart($this->sparkline($this->bucketSums(Pick::query(), 'picked_at', 'net_kg_keluar')))
                ->description($this->deltaDescription($stats['berat_keluar']['current'], $stats['berat_keluar']['previous'], 'kg'))
                ->descriptionIcon($this->deltaIcon($stats['berat_keluar']['current'], $stats['berat_keluar']['previous']))
                ->color('success'),

            Stat::make('Stock Mendekati Expiry', $stats['mendekati_expiry'])
                ->extraAttributes(['class' => $stats['mendekati_expiry'] > 0 ? 'wms-kpi-warning' : ''])
                ->icon('heroicon-o-exclamation-triangle')
                ->description('Dalam '.static::EXPIRY_WARNING_DAYS.' hari ke depan')
                ->color($stats['mendekati_expiry'] > 0 ? 'warning' : 'success'),

            Stat::make('Stok Sudah Expired', $stats['sudah_expired'])
                ->extraAttributes(['class' => $stats['sudah_expired'] > 0 ? 'wms-kpi-danger' : ''])
                ->icon('heroicon-o-exclamation-circle')
                ->description('Lewat tanggal kedaluwarsa, masih bersaldo')
                ->color($stats['sudah_expired'] > 0 ? 'danger' : 'success'),
        ];
    }
}
