<?php

namespace App\Filament\Widgets;

use App\Services\PendingGateOutService;
use Filament\Widgets\Widget;

class PendingGateOutAlertWidget extends Widget
{
    protected static string $view = 'filament.widgets.pending-gate-out-alert-widget';

    protected static bool $isLazy = false;

    protected int|string|array $columnSpan = 'full';

    public static function canView(): bool
    {
        return auth()->user()?->role?->canAccessBackOffice() ?? false;
    }

    protected function getViewData(): array
    {
        $service = app(PendingGateOutService::class);
        $query = $service->overdue();
        $total = (clone $query)->count();

        return [
            'total' => $total,
            'pending' => $total > 0
                ? $query->with(['cage.cageAsset', 'outboundOrder.customer'])->orderBy('picked_at')->orderBy('id')->limit(5)->get()
                : collect(),
            'warningMinutes' => $service->warningMinutes(),
        ];
    }
}
