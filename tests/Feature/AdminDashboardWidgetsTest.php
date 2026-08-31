<?php

namespace Tests\Feature;

use App\Filament\Widgets\OperationalOverviewWidget;
use App\Filament\Widgets\StockByCustomerWidget;
use Filament\Facades\Filament;
use Filament\Widgets\AccountWidget;
use Filament\Widgets\FilamentInfoWidget;
use Tests\TestCase;

/**
 * Review #1 T-3 (2026-08-31): Dashboard dulu tampil widget bawaan Filament
 * (kartu "Welcome" + kartu branding "filament v3.3.54") -- dihapus dari
 * registrasi panel. Widget sungguhan (OperationalOverviewWidget,
 * StockByCustomerWidget) sudah ada & dites terpisah (OperationalOverviewWidgetTest,
 * StockByCustomerWidgetTest) -- ini cuma pastikan keduanya benar-benar
 * TERPASANG di Dashboard (bukan cuma ada file-nya tapi tidak didaftarkan).
 */
class AdminDashboardWidgetsTest extends TestCase
{
    public function test_default_filament_branding_widgets_are_not_registered(): void
    {
        $widgets = Filament::getPanel('admin')->getWidgets();

        $this->assertNotContains(AccountWidget::class, $widgets);
        $this->assertNotContains(FilamentInfoWidget::class, $widgets);
    }

    public function test_operational_widgets_are_registered_on_dashboard(): void
    {
        $widgets = Filament::getPanel('admin')->getWidgets();

        $this->assertContains(OperationalOverviewWidget::class, $widgets);
        $this->assertContains(StockByCustomerWidget::class, $widgets);
    }
}
