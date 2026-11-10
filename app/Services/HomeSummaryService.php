<?php

namespace App\Services;

use App\CageStatus;
use App\Models\Cage;
use App\Models\Location;
use App\Models\Pick;

class HomeSummaryService
{
    public function snapshot(): array
    {
        $warningCages = Cage::where(fn ($q) => $q->where(fn ($q) => $q->expiredStock())
            ->orWhere(fn ($q) => $q->whereIn('status', [CageStatus::PENDING, CageStatus::STORED, CageStatus::PARTIAL, CageStatus::PICKED])
                ->whereHas('product', fn ($q) => $q->where('is_temporary', true))))->count();
        $lateExits = app(PendingGateOutService::class)->overdue()->count();

        return [
            'waiting_putaway' => Cage::where(fn ($q) => $q->where('status', CageStatus::PENDING)->orWhereNotNull('return_pending_at'))->count(),
            'waiting_loading' => Pick::whereNull('gateout_at')->whereHas('outboundOrder', fn ($q) => $q->where('status', 'proses'))->count(),
            'warning_cages' => $warningCages,
            'late_exits' => $lateExits,
            'warnings' => $warningCages + $lateExits,
            'occupancy' => Location::occupancySummary()['persen'],
        ];
    }
}
