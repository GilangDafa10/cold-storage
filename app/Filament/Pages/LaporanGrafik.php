<?php

namespace App\Filament\Pages;

use App\DashboardPeriod;
use App\Filament\Widgets\CageStatusChartWidget;
use App\Filament\Widgets\GoodsFlowChartWidget;
use App\Filament\Widgets\OperationalOverviewWidget;
use App\Filament\Widgets\WarehouseActivityChartWidget;
use App\Filament\Widgets\WarehouseSummaryWidget;
use Filament\Forms\Components\ToggleButtons;
use Filament\Forms\Form;
use Filament\Pages\Dashboard as BaseDashboard;
use Filament\Pages\Dashboard\Concerns\HasFiltersForm;
use Illuminate\Contracts\View\View;

class LaporanGrafik extends BaseDashboard
{
    use HasFiltersForm;

    protected static string $routePath = '/reports/charts';

    protected static ?string $title = 'Overview';

    protected static string $view = 'filament.pages.laporan-grafik';

    protected array $extraBodyAttributes = ['class' => 'wms-reports-screen'];

    public static function shouldRegisterNavigation(): bool
    {
        return false;
    }

    public static function canAccess(): bool
    {
        return auth()->user()?->role?->canAccessBackOffice() ?? false;
    }

    public function mount(): void
    {
        abort_unless(static::canAccess(), 403);
    }

    public function getSubheading(): string
    {
        return 'Ringkasan operasional cold storage.';
    }

    public function getHeader(): ?View
    {
        return view('filament.partials.report-header', [
            'periodOptions' => DashboardPeriod::options(),
            'periodStatePath' => 'filters.period',
            'selectedPeriod' => $this->filters['period'] ?? DashboardPeriod::default()->value,
            'showExport' => false,
        ]);
    }

    public function persistsFiltersInSession(): bool
    {
        return false;
    }

    public function filtersForm(Form $form): Form
    {
        return $form->schema([
            ToggleButtons::make('period')->label('Periode')->options(DashboardPeriod::options())
                ->default(DashboardPeriod::default()->value)->grouped()->required()->columnSpanFull(),
        ]);
    }

    public function getWidgets(): array
    {
        return array_merge(...array_values($this->getWidgetGroups()));
    }

    public function getWidgetGroups(): array
    {
        return [
            'summary' => [OperationalOverviewWidget::class],
            'trends' => [WarehouseActivityChartWidget::class, GoodsFlowChartWidget::class],
            'status' => [CageStatusChartWidget::class, WarehouseSummaryWidget::class],
        ];
    }
}
