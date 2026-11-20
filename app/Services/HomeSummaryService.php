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
        $occupancy = Location::occupancySummary();

        return [
            'waiting_putaway' => Cage::awaitingPlacement()->count(),
            'waiting_loading' => Pick::whereNull('gateout_at')->whereHas('outboundOrder', fn ($q) => $q->where('status', 'proses'))->count(),
            'warning_cages' => $warningCages,
            'late_exits' => $lateExits,
            'warnings' => $warningCages + $lateExits,
            'occupancy' => $occupancy['persen'],
            'occupancy_locations' => $occupancy['total'],
            'occupancy_empty_locations' => $occupancy['kosong'],
            'occupancy_occupied_locations' => $occupancy['total'] - $occupancy['kosong'],
            'occupancy_unlimited_locations' => $occupancy['unlimited'],
            'occupancy_mode' => match (true) {
                $occupancy['total'] === 0 => 'empty',
                $occupancy['unlimited'] === $occupancy['total'] => 'locations',
                $occupancy['capacity'] > 0 => 'capacity',
                default => 'unavailable',
            },
        ];
    }
}
