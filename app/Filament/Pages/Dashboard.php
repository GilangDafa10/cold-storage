<?php

namespace App\Filament\Pages;

use App\Filament\Widgets\AttentionWidget;
use App\Filament\Widgets\OperationalOverviewWidget;
use App\Filament\Widgets\RecentActivityWidget;
use App\Filament\Widgets\StockByCustomerWidget;
use Filament\Pages\Dashboard as BaseDashboard;
use Filament\Widgets\Widget;
use Filament\Widgets\WidgetConfiguration;

class Dashboard extends BaseDashboard
{
    // User minta judul "Dasbor" (terjemahan bawaan Filament untuk locale
    // 'id', lihat vendor/filament/filament/resources/lang/id/pages/dashboard.php
    // -- BUKAN teks yang kita tulis sendiri) diganti jadi "Home". Nav
    // label & page heading keduanya fallback ke $title kalau di-set
    // (lihat Filament\Pages\Dashboard::getNavigationLabel()/getTitle()),
    // jadi cukup override properti ini, tidak perlu sentuh file
    // terjemahan vendor.
    protected static ?string $title = 'Home';

    public function getSubheading(): string
    {
        return 'Ringkasan operasional cold storage hari ini.';
    }

    /**
     * UI redesign Fase 2/3 (2026-09-02) -- bug nyata ketemu SETELAH
     * deploy, dicek langsung lewat browser sungguhan (bukan kesalahan
     * subclass Dashboard ini): `Filament\Pages\Dashboard::getWidgets()`
     * bawaan balikin `Filament::getWidgets()` -- LITERAL SEMUA widget
     * yang ke-register di panel (lewat `discoverWidgets()`), bukan cuma
     * yang memang dimaksudkan untuk Dashboard. Sebelum Fase 3 ini cuma
     * kebetulan aman karena cuma ada 2 widget se-panel (OperationalOverviewWidget,
     * StockByCustomerWidget), keduanya memang untuk Dashboard. Begitu
     * Fase 3 nambah 6 widget baru untuk halaman Overview lain
     * (Inbound/Outbound/Invoicing/Putaway), SEMUANYA otomatis ikut
     * nongol di Dashboard juga -- bukan yang dimaksud. Override eksplisit
     * ke daftar aslinya, BUKAN `Filament::getWidgets()` mentah.
     *
     * @return array<class-string<Widget> | WidgetConfiguration>
     */
    public function getWidgets(): array
    {
        return [
            OperationalOverviewWidget::class,
            StockByCustomerWidget::class,
            // Insight batch (2026-09-02): dua widget baru -- "Perlu
            // Perhatian" (cage Hold/Damaged, mendekati expiry, invoice
            // terlama belum lunas) & cuplikan aktivitas terbaru. Lihat
            // docblock masing-masing widget untuk detail & batasan data.
            AttentionWidget::class,
            RecentActivityWidget::class,
        ];
    }
}
