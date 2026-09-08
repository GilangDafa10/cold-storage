<?php

namespace Tests\Feature;

use App\Filament\Widgets\GoodsFlowChartWidget;
use App\Filament\Widgets\InboundTrendChartWidget;
use App\Filament\Widgets\OutboundTrendChartWidget;
use App\Filament\Widgets\PutawayInflowChartWidget;
use App\Filament\Widgets\RevenueChartWidget;
use App\Models\User;
use Filament\Widgets\ChartWidget;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * User lapor (2026-09-08, screenshot): label sumbu-X grafik "Total
 * Invoice" numpuk tidak kebaca sama sekali begitu periode "1 Tahun"
 * dipilih (12 label bulan) -- cuma rapi di periode dengan sedikit label
 * (mis. "7 Hari"). Root cause: `maxRotation: 0` di opsi Chart.js MEMAKSA
 * label selalu horizontal, tidak dikasih ruang mundur (rotasi) buat muat
 * lebih banyak label -- cuma bisa skip sebagian (autoSkip) yang ternyata
 * tidak cukup untuk 12 label bulan sekaligus di lebar chart yang sempit.
 *
 * Ditemukan pola IDENTIK ter-copy-paste ke 5 widget chart sekaligus
 * (GoodsFlow, PutawayInflow, Revenue, InboundTrend, OutboundTrend) --
 * semuanya diperbaiki bersamaan (maxRotation: 45, minRotation: 0, biar
 * Chart.js boleh memiringkan label kalau perlu, tetap 0 derajat di
 * periode dengan sedikit label).
 */
class ChartWidgetXAxisRotationTest extends TestCase
{
    use RefreshDatabase;

    /** @return array<string, array{0: class-string<ChartWidget>}> */
    public static function widgetProvider(): array
    {
        return [
            'GoodsFlowChartWidget' => [GoodsFlowChartWidget::class],
            'PutawayInflowChartWidget' => [PutawayInflowChartWidget::class],
            'RevenueChartWidget' => [RevenueChartWidget::class],
            'InboundTrendChartWidget' => [InboundTrendChartWidget::class],
            'OutboundTrendChartWidget' => [OutboundTrendChartWidget::class],
        ];
    }

    /**
     * @param  class-string<ChartWidget>  $widgetClass
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('widgetProvider')]
    public function test_x_axis_allows_label_rotation_instead_of_forcing_horizontal_only(string $widgetClass): void
    {
        $this->actingAs(User::factory()->create());

        $widget = new $widgetClass;
        $method = new \ReflectionMethod($widget, 'getOptions');
        $method->setAccessible(true);
        $js = (string) $method->invoke($widget);

        $this->assertStringNotContainsString(
            'maxRotation: 0,',
            $js,
            "{$widgetClass}: maxRotation:0 MEMAKSA label sumbu-X selalu horizontal -- 12 label bulan (periode 1 Tahun) numpuk tidak kebaca. Harus boleh dirotasi."
        );
        $this->assertStringContainsString(
            'maxRotation: 45',
            $js,
            "{$widgetClass}: harus kasih Chart.js opsi memiringkan label sumbu-X sampai 45 derajat kalau tidak muat horizontal."
        );
    }
}
