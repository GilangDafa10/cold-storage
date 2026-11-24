<?php

namespace App\Services;

use App\CageStatus;
use App\Models\Cage;
use App\Models\Location;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

class StackAccessibilityService
{
    /**
     * Bentuk tumpukan aktif untuk seluruh lokasi milik cage kandidat.
     * Elemen pertama tiap lokasi adalah cage paling atas.
     *
     * @param  Collection<int, Cage>  $candidates
     * @return array<int, array<int, Cage>>
     */
    public function buildStacks(Collection $candidates): array
    {
        $locationIds = $candidates->pluck('location_id')->filter()->unique()->values();

        if ($locationIds->isEmpty()) {
            return [];
        }

        $claim = ['pendingInboundCages as has_offline_putaway' => fn ($query) => $query->whereNotNull('putaway_device_id')];
        $locations = Location::whereIn('id', $locationIds)->withExists($claim)->get()->keyBy('id');
        $rear = $locations->filter(fn ($location) => $location->usesBlockLayout() && $location->depth > 1);
        $frontLocations = $rear->isEmpty() ? collect() : Location::where(function ($query) use ($rear) {
            foreach ($rear as $location) {
                $query->orWhere(fn ($lane) => $lane->where('chamber', $location->chamber)->where('block', $location->block)
                    ->where('lane', $location->lane)->where('depth', '<', $location->depth));
            }
        })->withExists($claim)->orderBy('depth')->get();
        $lanes = $frontLocations->groupBy(fn ($cell) => $cell->chamber.'|'.$cell->block.'|'.$cell->lane);
        foreach ($locations as $location) {
            $front = $location->usesBlockLayout()
                ? $lanes->get($location->chamber.'|'.$location->block.'|'.$location->lane, collect())->filter(fn ($cell) => $cell->depth < $location->depth)->values()
                : collect();
            $location->setRelation('laneFrontLocations', $front);
            $locationIds = $locationIds->merge($front->pluck('id'))->unique()->values();
        }
        $frontLocations->each(fn ($cell) => $cell->setRelation('laneFrontLocations', collect()));
        $allLocations = $locations->union($frontLocations->keyBy('id'));
        foreach ($candidates as $candidate) {
            if ($location = $locations->get($candidate->location_id)) {
                $candidate->setRelation('location', $location);
            }
        }

        return Cage::query()
            ->whereIn('location_id', $locationIds)
            ->whereIn('status', [CageStatus::STORED, CageStatus::PARTIAL])
            ->with('cageAsset')
            ->orderBy('id')
            ->get()
            ->each(fn ($cage) => $cage->setRelation('location', $allLocations->get($cage->location_id)))
            ->groupBy('location_id')
            ->map(fn (Collection $cages) => $this->topFirst($cages))
            ->all();
    }

    /** @return list<Cage> */
    private function topFirst(Collection $cages): array
    {
        return $cages->sort(function (Cage $a, Cage $b): int {
            if ($a->stack_position !== null && $b->stack_position !== null && $a->stack_position !== $b->stack_position) {
                return $b->stack_position <=> $a->stack_position;
            }
            $placedA = $a->placed_at?->getTimestamp() ?? PHP_INT_MIN;
            $placedB = $b->placed_at?->getTimestamp() ?? PHP_INT_MIN;

            return ($placedB <=> $placedA) ?: ($b->id <=> $a->id);
        })->values()->all();
    }

    /** @param  array<int, array<int, Cage>>  $stacks */
    public function isTop(Cage $cage, array $stacks): bool
    {
        if (! $cage->location_id) {
            return false;
        }

        return ($stacks[$cage->location_id][0]->id ?? null) === $cage->id;
    }

    /** Calendar days continuously covered by a cage still in the same stack, keyed by cage ID. */
    public function overdueBurials(array $stacks, string $onDate, int $limit): array
    {
        $today = CarbonImmutable::parse($onDate)->startOfDay();
        $overdue = [];
        foreach ($stacks as $stack) {
            $firstCover = null;
            foreach ($stack as $cage) {
                $placed = $cage->placed_at?->toImmutable()->startOfDay();
                if ($firstCover !== null) {
                    $since = $placed ? $firstCover->max($placed) : $firstCover;
                    $days = (int) $since->diffInDays($today);
                    if ($days > $limit) {
                        $overdue[$cage->id] = $days;
                    }
                }
                if ($placed && ($firstCover === null || $placed->lt($firstCover))) {
                    $firstCover = $placed;
                }
            }
        }

        return $overdue;
    }

    /** @return Collection<int, array{id: int, code: ?string, location: string, days: int}> */
    public function overdueBuriedCages(string $onDate, int $limit): Collection
    {
        $active = Cage::whereIn('cages.status', [CageStatus::STORED, CageStatus::PARTIAL]);
        $cutoff = CarbonImmutable::parse($onDate)->startOfDay()->subDays($limit);
        // Filter entire stacks so recent covers and legacy rows without placement dates still participate.
        $locations = (clone $active)->select('location_id')->whereNotNull('location_id')->groupBy('location_id')
            ->havingRaw('COUNT(*) > 1 AND MIN(placed_at) < ?', [$cutoff]);
        $rows = $active->whereIn('cages.location_id', $locations)
            ->join('locations', 'locations.id', '=', 'cages.location_id')
            ->leftJoin('cage_assets', 'cage_assets.id', '=', 'cages.cage_asset_id')
            ->select('cages.id', 'cages.location_id', 'cages.stack_position', 'cages.placed_at', 'cages.receipt_number',
                'locations.kode as location_code', 'cage_assets.kode as asset_code')
            ->orderBy('cages.location_id')->orderBy('cages.id')->cursor();

        $alerts = collect();
        foreach ($rows->chunkWhile(fn (Cage $cage, $key, $group) => $cage->location_id === $group->last()->location_id) as $group) {
            $stack = $this->topFirst($group->collect());
            $days = $this->overdueBurials([$stack], $onDate, $limit);
            foreach ($stack as $cage) {
                if (isset($days[$cage->id])) {
                    $alerts->push([
                        'id' => $cage->id, 'code' => $cage->asset_code ?? $cage->receipt_number,
                        'location' => $cage->location_code, 'days' => $days[$cage->id],
                    ]);
                }
            }
        }

        return $alerts->sortBy([['days', 'desc'], ['id', 'asc']])->values();
    }

    /** @param  array<int, array<int, Cage>>  $stacks */
    public function isAccessible(Cage $cage, array $stacks): bool
    {
        return $this->isTop($cage, $stacks) && $this->isSideAccessible($cage, $stacks) && $cage->location?->status !== 'blocked'
            && ! ($cage->location && app(FloorLaneService::class)->hasOfflineClaim($cage->location));
    }

    public function isSideAccessible(Cage $cage, array $stacks): bool
    {
        $location = $cage->location;
        if (! $location?->usesBlockLayout()) {
            return true;
        }
        $front = $location->relationLoaded('laneFrontLocations') ? $location->getRelation('laneFrontLocations')
            : app(FloorLaneService::class)->peers($location)->where('depth', '<', $location->depth)->orderBy('depth')->get();
        if ($front->count() !== $location->depth - 1) {
            return false;
        }

        return app(FloorLaneService::class)->sideAccessState($location, $front, fn ($cell) => ! empty($stacks[$cell->id]))['accessible'];
    }

    /** @param  array<int, array<int, Cage>>  $stacks */
    public function blocker(Cage $cage, array $stacks): ?Cage
    {
        if ($cage->location?->usesBlockLayout() && ! $this->isSideAccessible($cage, $stacks)) {
            $front = $cage->location->relationLoaded('laneFrontLocations') ? $cage->location->getRelation('laneFrontLocations')
                : app(FloorLaneService::class)->peers($cage->location)->where('depth', '<', $cage->location->depth)->orderBy('depth')->get();
            foreach ($front as $cell) {
                if (! empty($stacks[$cell->id])) {
                    return $stacks[$cell->id][0];
                }
            }
        }
        if (! $cage->location_id || $this->isTop($cage, $stacks)) {
            return null;
        }

        return $stacks[$cage->location_id][0] ?? null;
    }

    /** @param  array<int, array<int, Cage>>  $stacks */
    public function removeTop(Cage $cage, array &$stacks): void
    {
        if ($this->isTop($cage, $stacks)) {
            array_shift($stacks[$cage->location_id]);
        }
    }

    /** @param  Collection<int, Cage>  $cages */
    public function sortAccessible(Collection $cages): Collection
    {
        return $cages->sort(function (Cage $a, Cage $b): int {
            $depthComparison = ($a->location?->depth ?? 1) <=> ($b->location?->depth ?? 1);
            if ($depthComparison !== 0) {
                return $depthComparison;
            }
            $locationComparison = strnatcasecmp($a->location?->kode ?? '', $b->location?->kode ?? '');
            if ($locationComparison !== 0) {
                return $locationComparison;
            }

            $placedA = $a->placed_at?->getTimestamp() ?? PHP_INT_MIN;
            $placedB = $b->placed_at?->getTimestamp() ?? PHP_INT_MIN;
            if ($placedA !== $placedB) {
                return $placedB <=> $placedA;
            }

            $partialA = $a->status === CageStatus::PARTIAL ? 0 : 1;
            $partialB = $b->status === CageStatus::PARTIAL ? 0 : 1;

            return ($partialA <=> $partialB) ?: ($a->id <=> $b->id);
        })->values();
    }

    public function selectionReason(Cage $cage, bool $revealedAfterPlannedPick = false): string
    {
        $location = $cage->location?->kode ?? 'tanpa lokasi';

        return $revealedAfterPlannedPick
            ? "Kelompok tertua; menjadi paling atas di lokasi {$location} setelah cage sebelumnya diambil."
            : "Kelompok tertua; cage paling atas di lokasi {$location}.";
    }

    /** @param  array<int, array<int, Cage>>  $stacks */
    public function accessibilityLabel(Cage $cage, array $stacks): string
    {
        if (! $cage->location_id) {
            return 'tanpa lokasi';
        }

        if ($cage->location?->status === 'blocked') {
            return 'lokasi tidak dapat digunakan';
        }

        $blocker = $this->blocker($cage, $stacks);

        return $this->isAccessible($cage, $stacks)
            ? 'paling atas'
            : ($blocker ? "terhalang {$blocker->cage_id}" : 'terhalang');
    }
}
