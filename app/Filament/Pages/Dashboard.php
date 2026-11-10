<?php

namespace App\Filament\Pages;

use App\Filament\Widgets\ActivityTimelineWidget;
use App\Filament\Widgets\AttentionWidget;
use App\Filament\Widgets\HomeOperationalWidget;
use App\Filament\Widgets\PendingGateOutAlertWidget;
use Filament\Pages\Dashboard as BaseDashboard;
use Filament\Widgets\Widget;
use Filament\Widgets\WidgetConfiguration;

class Dashboard extends BaseDashboard
{
    protected static string $routePath = '/home';

    public static function shouldRegisterNavigation(): bool
    {
        return auth()->user()?->role?->canAccessBackOffice() ?? false;
    }

    public function mount(): void
    {
        $role = auth()->user()?->role;
        if ($role && ! $role->canAccessBackOffice()) {
            $this->redirect($role->landingUrl());
        }
    }

    // User minta judul "Dasbor" (terjemahan bawaan Filament untuk locale
    // 'id', lihat vendor/filament/filament/resources/lang/id/pages/dashboard.php
    // -- BUKAN teks yang kita tulis sendiri) diganti jadi "Home". Nav
    // label & page heading keduanya fallback ke $title kalau di-set
    // (lihat Filament\Pages\Dashboard::getNavigationLabel()/getTitle()),
    // jadi cukup override properti ini, tidak perlu sentuh file
    // terjemahan vendor.
    protected static ?string $title = 'Home';

    protected static ?string $navigationIcon = 'heroicon-o-squares-2x2';

    protected static string $view = 'filament.pages.dashboard';

    public function getSubheading(): string
    {
        return 'Ringkasan operasional cold storage.';
    }

    public function getColumns(): int|string|array
    {
        return ['default' => 1, 'lg' => 2];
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
        return array_merge(...array_values($this->getWidgetGroups()));
    }

    /** @return array<string, array<class-string<Widget>>> */
    public function getWidgetGroups(): array
    {
        return [
            'alerts' => [PendingGateOutAlertWidget::class],
            'summary' => [HomeOperationalWidget::class],
            'attention' => [AttentionWidget::class],
            'activity' => [ActivityTimelineWidget::class],
        ];
    }
}
