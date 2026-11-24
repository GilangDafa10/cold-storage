<?php

namespace App\Services;

use App\CageStatus;
use App\Models\Cage;
use App\Models\Location;
use App\Models\Setting;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

/** Rekomendasi: zona wajib, ukuran kamar, kecepatan keluar, lalu blok customer. */
class LocationSuggestionService
{
    public function forPutaway(Cage $cage): ?Location
    {
        if ($cage->putaway_claim_token && $cage->planned_location_id) {
            // The device may already have placed the cage while offline.
            return $cage->plannedLocation;
        }

        return $this->suggest($cage);
    }

    public function suggest(Cage $cage, ?string $storageType = null, ?int $expectedCages = null, bool $preferNewLocations = false): ?Location
    {
        if ($cage->status === CageStatus::PARTIAL && $cage->return_pending_at) {
            return $this->suggestReturn($cage);
        }
        $lanes = app(FloorLaneService::class);
        if ($cage->planned_location_id) {
            $plannedQuery = Location::whereKey($cage->planned_location_id)->compatibleWith($cage)
                ->accessibleFromAisle()->where('status', '!=', 'blocked')->hasRoom($cage->id);
            $planned = $lanes->offlineFrontClearQuery($plannedQuery, $cage)->first();
            if ($planned?->acceptsStorage($cage->id)) {
                return $planned;
            }
        }
        if (! config('app.rack_storage_enabled', false)) {
            $storageType = 'floor';
        }
        $storageType ??= app(InboundStoragePlanService::class)->typeForCage($cage);
        if ($expectedCages === null && $cage->inbound_id) {
            $plan = app(InboundStoragePlanService::class)->forProduct($cage->inboundOrder?->storage_plans ?? [], (int) $cage->product_id);
            $expectedCages = $plan['expected_cages'] ?? null;
        }
        $query = Location::forReceiving()->where('status', '!=', 'blocked')
            ->when($storageType, fn ($q) => $q->where('location_type', $storageType))
            ->hasRoom($cage->id)->accessibleFromAisle()->compatibleWith($cage)
            ->orderByRaw('CASE WHEN kolom IS NULL THEN 1 ELSE 0 END')
            ->orderByRaw('LENGTH(chamber)')->orderBy('chamber')->orderBy('baris')
            ->orderByRaw('COALESCE(lane, kolom, 0)')->orderByRaw('COALESCE(depth, 0) DESC')->naturalOrder();
        if ($cage->product?->is_temporary) {
            $query->doesntHave('occupyingCages')->doesntHave('pendingInboundCages');
        }
        $candidates = $lanes->offlineFrontClearQuery($query, $cage)->get();
        if ($preferNewLocations) {
            $newLocations = $candidates->filter(fn (Location $location) => $location->usesBlockLayout() || $location->isRackSlot());
            if ($newLocations->isNotEmpty()) {
                $candidates = $newLocations;
            }
        }
        $rules = app(StorageZoneService::class)->rules();
        $threshold = Setting::forPrintConfig()?->large_lot_min_cages;
        $preferredSize = $storageType !== 'rack' && $threshold && $expectedCages
            ? ($expectedCages >= $threshold ? 'large' : 'medium') : null;
        $speed = $cage->customer?->outbound_speed;
        $blocks = $chambers = [];
        $existing = Cage::where('customer_id', $cage->customer_id)->whereKeyNot($cage->id ?? 0)
            ->where(fn ($q) => $q->where(fn ($physical) => $physical->whereIn('status', [CageStatus::STORED, CageStatus::PARTIAL])->whereNotNull('location_id'))
                ->orWhere(fn ($pending) => $pending->whereNotNull('planned_location_id')->where(fn ($active) => $active->where('status', CageStatus::PENDING)->orWhereNotNull('return_pending_at')->orWhereNotNull('in_transit_at'))))
            ->with(['location', 'plannedLocation'])->get();
        foreach ($existing as $item) {
            $positions = [];
            if (in_array($item->status, [CageStatus::STORED, CageStatus::PARTIAL], true) && $item->location) {
                $positions[] = $item->location;
            }
            if (($item->status === CageStatus::PENDING || $item->return_pending_at || $item->in_transit_at) && $item->plannedLocation) {
                $positions[] = $item->plannedLocation;
            }
            foreach ($positions as $location) {
                if (filled($location->block)) {
                    $blocks[$location->chamber.':'.$location->block] = true;
                }
                if ($item->product_id === (int) $cage->product_id) {
                    $chambers[$location->chamber] = true;
                }
            }
        }

        return $candidates->sort(function (Location $a, Location $b) use ($rules, $preferredSize, $speed, $blocks, $chambers): int {
            if ($preferredSize) {
                $comparison = (int) (($rules[$a->chamber]['size'] ?? null) !== $preferredSize)
                    <=> (int) (($rules[$b->chamber]['size'] ?? null) !== $preferredSize);
                if ($comparison !== 0) {
                    return $comparison;
                }
            }
            if (in_array($speed, ['fast', 'slow'], true)) {
                // Only explicit lane numbers describe door distance; legacy columns do not.
                $comparison = (int) ! $a->lane <=> (int) ! $b->lane;
                if ($comparison !== 0) {
                    return $comparison;
                }
                if ($a->lane && $b->lane && $a->lane !== $b->lane) {
                    return $speed === 'slow' ? $b->lane <=> $a->lane : $a->lane <=> $b->lane;
                }
            }
            $comparison = (int) ! isset($blocks[$a->chamber.':'.$a->block]) <=> (int) ! isset($blocks[$b->chamber.':'.$b->block]);
            if ($comparison !== 0) {
                return $comparison;
            }

            return (int) ! isset($chambers[$a->chamber]) <=> (int) ! isset($chambers[$b->chamber]);
        })->first();
    }

    /** Return stock follows its existing stack/lane, not the original arrival forecast. */
    private function suggestReturn(Cage $cage): ?Location
    {
        // A prepared PDA may already have placed the cage offline. Never retarget its task.
        if ($cage->putaway_device_id && $cage->putaway_claim_token) {
            return Location::find($cage->planned_location_id);
        }

        $offlineFront = DB::table('locations as return_front')->selectRaw('1')
            ->whereColumn('return_front.chamber', 'locations.chamber')->whereColumn('return_front.block', 'locations.block')
            ->whereColumn('return_front.lane', 'locations.lane')->whereColumn('return_front.depth', '<', 'locations.depth')
            ->whereExists(function ($pending) {
                $pending->selectRaw('1')->from('cages as return_claim')->whereColumn('return_claim.planned_location_id', 'return_front.id')
                    ->whereNotNull('return_claim.putaway_device_id')
                    ->where(fn ($q) => $q->where('return_claim.status', 'PENDING')->orWhereNotNull('return_claim.return_pending_at')->orWhereNotNull('return_claim.in_transit_at'));
            });
        $candidates = Location::forReceiving()->whereNotNull('kolom')->where('status', '!=', 'blocked')
            ->hasRoom($cage->id)->accessibleFromAisle()->compatibleWith($cage)
            ->where(fn ($q) => $q->whereNull('locations.block')->orWhere('locations.location_type', '!=', 'floor')->orWhereNotExists($offlineFront))
            ->withCount('occupyingCages')
            ->withCount(['pendingInboundCages as other_reservations_count' => fn ($q) => $q->whereKeyNot($cage->id)])
            ->orderByRaw('COALESCE(depth, 0) DESC')->naturalOrder()->get();
        // The pick retains the true origin even if weighing reserved a fallback destination.
        $sourceCode = $cage->picks()->whereNotNull('admin_weighed_at')->orderByDesc('admin_weighed_at')->orderByDesc('id')->value('source_location_code');
        $original = $sourceCode
            ? $candidates->first(fn (Location $location) => $location->kode === $sourceCode || $location->legacy_kode === $sourceCode)
            : $candidates->firstWhere('id', $cage->planned_location_id);
        if ($original) {
            return $original;
        }

        $sameSku = Cage::whereKeyNot($cage->id)->where('customer_id', $cage->customer_id)->where('product_id', $cage->product_id)
            ->where(fn ($q) => $q->where(fn ($q) => $q->whereIn('status', [CageStatus::STORED, CageStatus::PARTIAL])->whereNotNull('location_id'))
                ->orWhere(fn ($q) => $q->whereNotNull('planned_location_id')->where(fn ($q) => $q->where('status', CageStatus::PENDING)->orWhereNotNull('return_pending_at')->orWhereNotNull('in_transit_at'))))
            ->with(['location', 'plannedLocation'])->get();
        $lanes = $stacks = [];
        foreach ($sameSku as $item) {
            $positions = [];
            if (in_array($item->status, [CageStatus::STORED, CageStatus::PARTIAL], true) && $item->location) {
                $positions[] = $item->location;
            }
            if (($item->status === CageStatus::PENDING || $item->return_pending_at || $item->in_transit_at) && $item->plannedLocation) {
                $positions[] = $item->plannedLocation;
            }
            foreach ($positions as $position) {
                $stacks[$position->id] = true;
                if ($position->usesBlockLayout()) {
                    $lanes[$position->chamber.':'.$position->block.':'.$position->lane] = true;
                }
            }
        }

        return $candidates->first(fn (Location $location) => isset($stacks[$location->id])
            || ($location->usesBlockLayout() && isset($lanes[$location->chamber.':'.$location->block.':'.$location->lane])))
            ?? $candidates->first(fn (Location $location) => $location->occupying_cages_count === 0 && $location->other_reservations_count === 0);
    }

    /**
     * Revisi B2 (spek 4.4/5.4): daftar lokasi yang bisa dipilih driver --
     * tidak blocked dan masih ada ruang (`hasRoom`, termasuk kapasitas NULL
     * = tidak dibatasi), urutan natural. `$kamar` menyaring satu chamber.
     * Setiap lokasi membawa `cages_count` (isi saat ini).
     *
     * @return Collection<int, Location>
     */
    public function availableLocations(?string $kamar = null, ?int $exceptCageId = null)
    {
        $cage = $exceptCageId ? Cage::find($exceptCageId) : null;

        return Location::forReceiving()
            ->where('status', '!=', 'blocked')
            ->orderByRaw('CASE WHEN kolom IS NULL THEN 1 ELSE 0 END')
            ->hasRoom($exceptCageId)->accessibleFromAisle()
            ->when($cage, function ($query) use ($cage) {
                $lanes = app(FloorLaneService::class);
                $lanes->compatibleQuery($query, $cage);
                $lanes->offlineFrontClearQuery($query, $cage);
            })
            ->when(filled($kamar), fn (Builder $q) => $q->where('chamber', $kamar))
            ->withCount(['cages' => fn (Builder $q) => $q->whereIn('status', [CageStatus::STORED, CageStatus::PARTIAL])])
            ->withCount(['pendingInboundCages as inbound_reservations_count' => fn ($q) => $q->when($exceptCageId, fn ($q) => $q->whereKeyNot($exceptCageId))])
            ->naturalOrder()
            ->get();
    }

    /** Daftar kamar (chamber) yang masih punya lokasi tersedia, urutan natural. */
    public function availableChambers(?int $exceptCageId = null): array
    {
        return $this->availableLocations(exceptCageId: $exceptCageId)->pluck('chamber')->unique()->values()->all();
    }
}
