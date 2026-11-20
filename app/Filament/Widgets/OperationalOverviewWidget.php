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
use Filament\Support\Enums\IconPosition;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;
use Illuminate\Support\HtmlString;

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
        $occupancy = Location::occupancySummary();

        return [
            'occupancy' => $occupancy,
            'cage_tersimpan' => LaporanStockByLocation::reportQuery()->count(),
            'okupansi_persen' => $occupancy['persen'],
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
            // Saldo cage berubah saat partial pick. Berat keluar mengikuti
            // gateout_at yang sama dengan Laporan Outbound dan Arus Barang.
            'berat_masuk' => $this->sumWithComparison(Cage::query(), 'tgl_masuk', Cage::inboundNetKgExpression()),
            'berat_keluar' => $this->sumWithComparison(Pick::exited(), 'gateout_at', 'net_kg_keluar'),
        ];
    }

    protected function weightValue(float $weight): HtmlString
    {
        $value = rtrim(rtrim(number_format($weight, 2), '0'), '.');

        return new HtmlString($value.'<span class="wms-stat-unit"> kg</span>');
    }

    protected function getStats(): array
    {
        $stats = $this->computeStats();
        $period = $this->period();
        $suffix = $period->label();

        return [
            Stat::make('Cage tersimpan', $stats['cage_tersimpan'])
                ->icon('heroicon-o-archive-box')
                ->description('Posisi saat ini')
                ->color('primary'),

            Stat::make($stats['occupancy']['capacity'] > 0 ? 'Okupansi' : 'Lokasi terisi', $stats['occupancy']['capacity'] > 0 ? $stats['okupansi_persen'].'%' : $stats['occupancy']['total'] - $stats['occupancy']['kosong'])
                ->extraAttributes(['data-occupancy' => $stats['occupancy']['capacity'] > 0 ? $stats['okupansi_persen'] : null])
                ->icon('heroicon-o-chart-pie')
                ->description($stats['occupancy']['capacity'] > 0 ? 'Kapasitas terpakai' : ($stats['occupancy']['total'] ? 'Kapasitas tidak dibatasi' : 'Belum ada lokasi aktif'))
                ->color('primary'),

            Stat::make("Inbound {$suffix}", $stats['inbound']['current'])
                ->icon('heroicon-o-arrow-down-tray')
                ->description($this->deltaDescription($stats['inbound']['current'], $stats['inbound']['previous']))
                ->descriptionIcon($this->deltaIcon($stats['inbound']['current'], $stats['inbound']['previous']), IconPosition::Before)
                ->color('primary'),

            Stat::make("Outbound {$suffix}", $stats['outbound']['current'])
                ->icon('heroicon-o-arrow-up-tray')
                ->description($this->deltaDescription($stats['outbound']['current'], $stats['outbound']['previous']))
                ->descriptionIcon($this->deltaIcon($stats['outbound']['current'], $stats['outbound']['previous']), IconPosition::Before)
                ->color('success'),

            Stat::make("Berat Masuk {$suffix}", $this->weightValue($stats['berat_masuk']['current']))
                ->icon('heroicon-o-scale')
                ->description($this->deltaDescription($stats['berat_masuk']['current'], $stats['berat_masuk']['previous'], 'kg'))
                ->descriptionIcon($this->deltaIcon($stats['berat_masuk']['current'], $stats['berat_masuk']['previous']), IconPosition::Before)
                ->color('info'),

            Stat::make("Berat Keluar {$suffix}", $this->weightValue($stats['berat_keluar']['current']))
                ->icon('heroicon-o-truck')
                ->description($this->deltaDescription($stats['berat_keluar']['current'], $stats['berat_keluar']['previous'], 'kg'))
                ->descriptionIcon($this->deltaIcon($stats['berat_keluar']['current'], $stats['berat_keluar']['previous']), IconPosition::Before)
                ->color('success'),

        ];
    }
}
