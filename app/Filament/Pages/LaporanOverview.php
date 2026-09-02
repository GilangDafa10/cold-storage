<?php

namespace App\Filament\Pages;

use App\CageStatus;
use App\Models\Cage;
use App\Models\InboundOrder;
use App\Models\Location;
use App\Models\OutboundOrder;
use Filament\Pages\Page;

class LaporanOverview extends Page
{
    protected static ?string $navigationIcon = 'heroicon-o-document-chart-bar';

    protected static ?string $navigationGroup = 'Laporan';

    protected static ?string $navigationLabel = 'Overview';

    protected static ?int $navigationSort = -1;

    // Review #1 3.6: URL Inggris, teks layar Indonesia.
    protected static ?string $slug = 'reports-overview';

    protected static ?string $title = 'Overview Laporan';

    protected static string $view = 'filament.pages.laporan-overview';

    public static function canAccess(): bool
    {
        return auth()->user()?->role?->canAccessBackOffice() ?? false;
    }

    public int $cageTersimpan;

    public float $occupancyPercentage;

    public int $inboundThisMonth;

    public int $outboundThisMonth;

    public int $nearExpiry;

    public function mount(): void
    {
        $this->cageTersimpan = LaporanStockByLocation::reportQuery()->count();
        $this->occupancyPercentage = Location::occupancySummary()['persen'];
        $this->inboundThisMonth = InboundOrder::whereMonth('tanggal', now()->month)->whereYear('tanggal', now()->year)->count();
        $this->outboundThisMonth = OutboundOrder::whereMonth('tanggal', now()->month)->whereYear('tanggal', now()->year)->count();
        $this->nearExpiry = Cage::whereIn('status', [CageStatus::STORED, CageStatus::PARTIAL, CageStatus::PICKED])
            ->whereNotNull('expiry_date')
            ->whereBetween('expiry_date', [today(), today()->addDays(7)])
            ->count();
    }

    // UI redesign Fase 2 (2026-09-02): halaman ini murni hub tautan ke
    // 6 laporan (sengaja TIDAK dikasih chart baru di Fase 3 -- tiap
    // laporan yang ditautkan sudah datanya lengkap masing-masing,
    // duplikasi chart di sini cuma akan mengulang, bukan insight baru).
    public function getSubheading(): string
    {
        return 'Ringkasan lintas laporan & tautan cepat ke tiap laporan.';
    }
}
