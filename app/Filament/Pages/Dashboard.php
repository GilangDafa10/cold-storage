<?php

namespace App\Filament\Pages;

use Filament\Pages\Dashboard as BaseDashboard;

/**
 * UI redesign Fase 2 (2026-09-02): satu-satunya alasan class ini ada --
 * menambah subheading. Sebelum ini panel pakai `Filament\Pages\Dashboard`
 * bawaan langsung (lihat AdminPanelProvider::pages()), tidak ada
 * override apa pun -- semua widget (OperationalOverviewWidget,
 * StockByCustomerWidget) TETAP terpasang otomatis lewat
 * `discoverWidgets()`, tidak dipindah/didaftar ulang di sini.
 */
class Dashboard extends BaseDashboard
{
    public function getSubheading(): string
    {
        return 'Ringkasan operasional cold storage hari ini.';
    }
}
