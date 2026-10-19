<?php

namespace App\Services;

use App\CageStatus;
use App\Models\Cage;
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

        return Cage::query()
            ->whereIn('location_id', $locationIds)
            ->whereIn('status', [CageStatus::STORED, CageStatus::PARTIAL])
            ->with(['location', 'cageAsset'])
            ->get()
            ->groupBy('location_id')
            ->map(fn (Collection $cages) => $cages
                ->sort(function (Cage $a, Cage $b): int {
                    if ($a->stack_position !== null && $b->stack_position !== null && $a->stack_position !== $b->stack_position) {
                        return $b->stack_position <=> $a->stack_position;
                    }
                    $placedA = $a->placed_at?->getTimestamp() ?? PHP_INT_MIN;
                    $placedB = $b->placed_at?->getTimestamp() ?? PHP_INT_MIN;

                    return ($placedB <=> $placedA) ?: ($b->id <=> $a->id);
                })
                ->values()
                ->all())
            ->all();
    }

    /** @param  array<int, array<int, Cage>>  $stacks */
    public function isTop(Cage $cage, array $stacks): bool
    {
        if (! $cage->location_id) {
            return false;
        }

        return ($stacks[$cage->location_id][0]->id ?? null) === $cage->id;
    }

    /** @param  array<int, array<int, Cage>>  $stacks */
    public function isAccessible(Cage $cage, array $stacks): bool
    {
        return $this->isTop($cage, $stacks) && $cage->location?->status !== 'blocked';
    }

    /** @param  array<int, array<int, Cage>>  $stacks */
    public function blocker(Cage $cage, array $stacks): ?Cage
    {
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

        return $this->isTop($cage, $stacks)
            ? 'paling atas'
            : ($blocker ? "terhalang {$blocker->cage_id}" : 'terhalang');
    }
}
