<?php

namespace Tests\Feature;

use App\Filament\Widgets\GoodsFlowChartWidget;
use App\Filament\Widgets\InboundTrendChartWidget;
use App\Filament\Widgets\OutboundTrendChartWidget;
use App\Filament\Widgets\PutawayInflowChartWidget;
use App\Filament\Widgets\RevenueChartWidget;
use App\Filament\Widgets\WarehouseActivityChartWidget;
use App\Models\User;
use Filament\Widgets\ChartWidget;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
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
            'WarehouseActivityChartWidget' => [WarehouseActivityChartWidget::class],
            'PutawayInflowChartWidget' => [PutawayInflowChartWidget::class],
            'RevenueChartWidget' => [RevenueChartWidget::class],
            'InboundTrendChartWidget' => [InboundTrendChartWidget::class],
            'OutboundTrendChartWidget' => [OutboundTrendChartWidget::class],
        ];
    }

    /**
     * @param  class-string<ChartWidget>  $widgetClass
     */
    #[DataProvider('widgetProvider')]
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

    /**
     * Insiden production 2026-09-08 (LANGSUNG saat fix maxRotation di
     * atas ini di-deploy -- ironisnya persis kelas bug yang sama sudah
     * ditemukan & didokumentasikan panjang lebar 2x sebelumnya sesi ini
     * di barcode-scan-input.blade.php): komentar penjelasan yang
     * ditambahkan untuk fix maxRotation menulis kutip dua literal
     * ("1 Tahun") DI DALAM heredoc `RawJs::make(<<<'JS' ... JS)` milik
     * getOptions(). Vendor Filament sendiri
     * (vendor/filament/widgets/resources/views/chart.blade.php) me-render
     * `getOptions()` mentah-mentah lewat `@js(...)` DI DALAM atribut
     * HTML `x-data="chart({... options: @js($this->getOptions()) ...})"`
     * -- RawJs SENGAJA bypass JSON-encoding (itu tujuannya, supaya bisa
     * emit callback JS literal), jadi kutip dua di manapun di dalam
     * string RawJs (termasuk di komentar `//`) menutup atribut x-data
     * lebih awal dari sudut pandang parser HTML BROWSER, merusak
     * inisialisasi Chart.js total -- sisa JS-nya bocor jadi teks di
     * halaman, PERSIS gejala yang sudah pernah terjadi (dan sudah
     * diperbaiki) di komponen scan barcode.
     *
     * Test ini scan SEMUA subclass ChartWidget di app ini secara
     * otomatis (bukan daftar hardcoded) -- widget chart baru yang
     * ditambahkan nanti otomatis ikut terlindungi tanpa perlu ingat
     * update test ini satu-satu.
     */
    public function test_no_chart_widget_getoptions_contains_literal_double_quotes(): void
    {
        $this->actingAs(User::factory()->create());

        $widgetsDir = app_path('Filament/Widgets');
        $failures = [];
        $checked = 0;

        foreach (glob($widgetsDir.'/*.php') as $file) {
            $class = 'App\\Filament\\Widgets\\'.basename($file, '.php');

            if (! class_exists($class)) {
                continue;
            }

            $reflection = new \ReflectionClass($class);

            if (! $reflection->isSubclassOf(ChartWidget::class) || $reflection->isAbstract()) {
                continue;
            }

            if (! $reflection->hasMethod('getOptions')) {
                continue;
            }

            $method = $reflection->getMethod('getOptions');
            $method->setAccessible(true);
            $result = $method->invoke($reflection->newInstance());
            $js = (string) $result;
            $checked++;

            if (str_contains($js, '"')) {
                $failures[] = $class;
            }
        }

        $this->assertGreaterThan(0, $checked, 'Tidak ada ChartWidget yang ke-scan -- sesuaikan lagi cara discovery-nya kalau struktur folder berubah.');
        $this->assertEmpty(
            $failures,
            'ChartWidget berikut punya kutip dua literal di dalam getOptions() -- Filament merender ini di dalam atribut HTML x-data="chart({...})" via @js(), jadi kutip dua di manapun (termasuk di komentar //) menutup atribut lebih awal & merusak Chart.js total: '.implode(', ', $failures)
        );
    }
}
