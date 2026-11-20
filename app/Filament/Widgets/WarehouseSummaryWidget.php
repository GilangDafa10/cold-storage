<?php

namespace App\Filament\Widgets;

use App\Models\Invoice;
use App\Models\Location;
use App\Services\ReportAnalyticsService;
use Filament\Widgets\Widget;

class WarehouseSummaryWidget extends Widget
{
    protected static string $view = 'filament.widgets.warehouse-summary-widget';

    protected static bool $isLazy = false;

    public static function canView(): bool
    {
        return auth()->user()?->role?->canAccessBackOffice() ?? false;
    }

    public function computeSummary(): array
    {
        $occupancy = app(ReportAnalyticsService::class)->occupancySummary(Location::query()->withCount('occupyingCages'));
        $capacity = $occupancy['capacity'];
        $used = $occupancy['used'];
        $counts = Invoice::query()->selectRaw('status, COUNT(*) as total')->groupBy('status')->pluck('total', 'status');
        $invoices = collect(['draft', 'terbit', 'lunas'])->mapWithKeys(fn (string $status) => [$status => (int) ($counts[$status] ?? 0)])->all();

        return [
            'occupancy' => $occupancy,
            'capacity' => $capacity,
            'used' => $used,
            'available' => max(0, $capacity - $used),
            'invoices' => $invoices,
            'invoiceTotal' => array_sum($invoices),
        ];
    }

    protected function getViewData(): array
    {
        return $this->computeSummary();
    }
}
