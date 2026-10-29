<?php

namespace Tests\Feature;

use App\Filament\Pages\Dashboard;
use App\Filament\Widgets\ActivityTimelineWidget;
use App\Filament\Widgets\AttentionWidget;
use App\Filament\Widgets\CageStatusChartWidget;
use App\Filament\Widgets\GoodsFlowChartWidget;
use App\Filament\Widgets\OperationalOverviewWidget;
use App\Filament\Widgets\PendingGateOutAlertWidget;
use App\Filament\Widgets\StockByCustomerWidget;
use App\Filament\Widgets\WarehouseActivityChartWidget;
use App\Filament\Widgets\WarehouseSummaryWidget;
use App\Models\User;
use Filament\Facades\Filament;
use Filament\Widgets\AccountWidget;
use Filament\Widgets\FilamentInfoWidget;
use Illuminate\Foundation\Testing\RefreshDatabase;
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
    use RefreshDatabase;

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

    /**
     * UI redesign Fase 2/3 (2026-09-02) -- bug nyata ketemu setelah
     * deploy (dicek langsung di intern.getcore.id, bukan asumsi): widget
     * baru Fase 3 (InboundOverviewStatsWidget dkk, untuk halaman Overview
     * lain) ikut nongol di Dashboard juga. Root cause: test di atas
     * ("registered on dashboard") cuma ngecek REGISTRASI PANEL-WIDE
     * (`Filament::getPanel()->getWidgets()`), BUKAN widget list Dashboard
     * PAGE-nya sendiri -- dua hal beda. `Filament\Pages\Dashboard::getWidgets()`
     * bawaan balikin SEMUA widget panel-wide, jadi begitu widget baru
     * ditambah (untuk Inbound/Outbound/dst, bukan Dashboard), otomatis
     * ikut ke Dashboard juga tanpa disadari. `App\Filament\Pages\Dashboard::getWidgets()`
     * di-override eksplisit untuk mencegah ini -- test ini yang
     * memverifikasi override-nya, beda dari test panel-wide di atas.
     */
    public function test_dashboard_page_widgets_do_not_leak_other_overview_widgets(): void
    {
        $this->actingAs(User::factory()->create());

        $widgets = (new Dashboard)->getWidgets();

        $this->assertSame([
            PendingGateOutAlertWidget::class,
            OperationalOverviewWidget::class,
            AttentionWidget::class,
            WarehouseActivityChartWidget::class,
            WarehouseSummaryWidget::class,
            CageStatusChartWidget::class,
            GoodsFlowChartWidget::class,
            ActivityTimelineWidget::class,
        ], $widgets);
    }

    /**
     * Bug nyata ketemu di production (2026-09-23, laporan user langsung):
     * scroll Dashboard -> error 500 "Public method [__lazyLoad] not
     * found on component" (Livewire\Exceptions\MethodNotFoundException).
     * Root cause: Filament menandai widget "lazy" secara default
     * (protected static bool $isLazy = true, lewat CanBeLazy trait) --
     * begitu widget di-scroll ke viewport, browser kirim panggilan
     * resume yang gagal (indikasi kuat isu timing/race Livewire 3.8.5 +
     * Filament 3.3.54 saat beberapa widget lazy resume hampir bersamaan
     * di satu halaman -- diuji terisolasi, __lazyLoad jalan normal
     * sendirian, jadi bukan bug di logic widget itu sendiri). Fix:
     * matikan lazy loading di semua widget Dashboard (manfaatnya minim
     * untuk skala data app ini, tidak sepadan risiko error-nya).
     */
    public function test_dashboard_widgets_have_lazy_loading_disabled(): void
    {
        foreach ((new Dashboard)->getWidgets() as $widgetClass) {
            $this->assertFalse(
                $widgetClass::isLazy(),
                "{$widgetClass} harus \$isLazy = false -- lazy loading memicu error 500 __lazyLoad di production (2026-09-23).",
            );
        }
    }

    public function test_home_follows_the_approved_six_card_and_paired_chart_layout(): void
    {
        $this->actingAs(User::factory()->supervisor()->create());
        $dashboard = new Dashboard;
        $widgets = $dashboard->getWidgets();

        $this->assertCount(8, $widgets);
        $this->assertSame($widgets, array_values(array_unique($widgets)));
        $this->assertSame(
            ['alerts', 'summary', 'attention', 'operations', 'inventory'],
            array_keys($dashboard->getWidgetGroups()),
        );
        $this->assertSame(['default' => 1, 'lg' => 2], $dashboard->getColumns());

        $this->get('/cold-storage/admin/home')->assertOk()->assertSeeInOrder([
            'wms-dashboard-summary',
            'wms-dashboard-attention',
            'wms-dashboard-operations',
            'wms-dashboard-inventory',
        ], false);
    }
}
