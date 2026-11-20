<?php

namespace App\Services;

use App\Models\Cage;
use App\Models\Location;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Floor access uses persisted lane/depth, independently of barcode spelling. */
class FloorLaneService
{
    /** Read-side snapshot shared by the map and stack inspection; never reserves a position. */
    public function sideAccessState(Location $location, Collection $front, callable $occupied): array
    {
        if (! $location->usesBlockLayout()) {
            return ['accessible' => true, 'blockers' => [], 'message' => null];
        }
        $missing = $front->count() !== $location->depth - 1;
        $blockers = $front->filter($occupied)->pluck('kode')->values()->all();
        $claims = $front->filter(fn ($cell) => $this->hasOfflineClaim($cell))->pluck('kode')->values()->all();
        $messages = [];
        if ($missing) {
            $messages[] = 'Petak depan belum terdaftar. Akses belakang belum dapat dipastikan.';
        }
        if ($blockers) {
            $messages[] = 'Akses terhalang petak '.implode(', ', $blockers).'. Kosongkan petak depan terlebih dahulu.';
        }
        if ($claims) {
            $messages[] = 'Petak depan '.implode(', ', $claims).' sedang dikunci untuk peletakan offline. Tunggu sinkronisasi.';
        }

        return ['accessible' => ! $missing && ! $blockers && ! $claims, 'blockers' => $blockers, 'message' => $messages ? implode(' ', $messages) : null];
    }

    public function hasOfflineClaim(Location $location): bool
    {
        return (bool) ($location->getAttribute('has_offline_putaway') ?? $location->hasOfflinePutaway());
    }

    public function offlineFrontClearQuery(Builder $query, Cage $cage): Builder
    {
        if ($cage->putaway_device_id) {
            return $query;
        }
        $claim = DB::table('locations as claim_front')->selectRaw('1')
            ->whereColumn('claim_front.chamber', 'locations.chamber')->whereColumn('claim_front.block', 'locations.block')
            ->whereColumn('claim_front.lane', 'locations.lane')->whereColumn('claim_front.depth', '<', 'locations.depth')
            ->whereExists(fn ($cargo) => $cargo->selectRaw('1')->from('cages as offline_cargo')
                ->whereColumn('offline_cargo.planned_location_id', 'claim_front.id')->whereNotNull('offline_cargo.putaway_device_id')
                ->where(fn ($active) => $active->where('offline_cargo.status', 'PENDING')->orWhereNotNull('offline_cargo.return_pending_at')->orWhereNotNull('offline_cargo.in_transit_at')));

        return $query->whereNotExists($claim);
    }

    public function pendingBackClearQuery(Builder $query, Cage $cage): Builder
    {
        $pending = DB::table('locations as pending_back')->selectRaw('1')
            ->whereColumn('pending_back.chamber', 'locations.chamber')->whereColumn('pending_back.block', 'locations.block')
            ->whereColumn('pending_back.lane', 'locations.lane')->whereColumn('pending_back.depth', '>', 'locations.depth')
            ->whereExists(fn ($cargo) => $cargo->selectRaw('1')->from('cages as queued_cargo')
                ->whereColumn('queued_cargo.planned_location_id', 'pending_back.id')->where('queued_cargo.id', '!=', $cage->id ?? 0)
                ->where(fn ($active) => $active->where('queued_cargo.status', 'PENDING')->orWhereNotNull('queued_cargo.return_pending_at')->orWhereNotNull('queued_cargo.in_transit_at')));

        return $query->whereNotExists($pending);
    }

    public function peers(Location $location): Builder
    {
        return Location::query()->where('chamber', $location->chamber)->where('block', $location->block)->where('lane', $location->lane);
    }

    /** Call after the customer lock. Lock whole lanes in a deterministic order. */
    public function lockLocations(array $ids): Collection
    {
        $ids = array_values(array_unique(array_filter($ids)));
        $contexts = Location::whereIn('id', $ids)->get();

        return Location::where(function ($query) use ($ids, $contexts) {
            $query->whereIn('id', $ids);
            foreach ($contexts->filter->usesBlockLayout() as $location) {
                $query->orWhere(fn ($lane) => $lane->where('chamber', $location->chamber)->where('block', $location->block)->where('lane', $location->lane));
            }
        })->orderBy('id')->lockForUpdate()->get()->keyBy('id');
    }

    public function accessibleQuery(Builder $query): Builder
    {
        $front = DB::table('locations as lane_front')->whereColumn('lane_front.chamber', 'locations.chamber')
            ->whereColumn('lane_front.block', 'locations.block')->whereColumn('lane_front.lane', 'locations.lane')
            ->whereColumn('lane_front.depth', '<', 'locations.depth');
        $blocked = (clone $front)->selectRaw('1')->whereExists(function ($cargo) {
            $cargo->selectRaw('1')->from('cages as front_cargo')->whereColumn('front_cargo.location_id', 'lane_front.id')->whereIn('front_cargo.status', ['STORED', 'PARTIAL']);
        });

        return $query->where(fn ($where) => $where->whereNull('locations.block')->orWhere('locations.location_type', '!=', 'floor')
            ->orWhere(fn ($floor) => $floor->whereNotExists($blocked)
                ->whereRaw('(select count(*) from locations as required_front where required_front.chamber = locations.chamber and required_front.block = locations.block and required_front.lane = locations.lane and required_front.depth < locations.depth) = locations.depth - 1')));
    }

    public function compatibleQuery(Builder $query, Cage $cage): Builder
    {
        $conflicts = DB::table('locations as lane_peer')->selectRaw('1')
            ->whereColumn('lane_peer.chamber', 'locations.chamber')->whereColumn('lane_peer.block', 'locations.block')
            ->whereColumn('lane_peer.lane', 'locations.lane')
            ->whereExists(function ($cargo) use ($cage) {
                $cargo->selectRaw('1')->from('cages as lane_cargo')->where('lane_cargo.id', '!=', $cage->id ?? 0)
                    ->where(fn ($different) => $different->where('lane_cargo.customer_id', '!=', $cage->customer_id)->orWhere('lane_cargo.product_id', '!=', $cage->product_id))
                    ->where(fn ($positions) => $positions
                        ->where(fn ($physical) => $physical->whereColumn('lane_cargo.location_id', 'lane_peer.id')->whereIn('lane_cargo.status', ['STORED', 'PARTIAL']))
                        ->orWhere(fn ($pending) => $pending->whereColumn('lane_cargo.planned_location_id', 'lane_peer.id')
                            ->where(fn ($active) => $active->where('lane_cargo.status', 'PENDING')->orWhereNotNull('lane_cargo.return_pending_at')->orWhereNotNull('lane_cargo.in_transit_at'))));
            });
        $assignedOther = DB::table('locations as assigned_peer')->selectRaw('1')->whereColumn('assigned_peer.chamber', 'locations.chamber')
            ->whereColumn('assigned_peer.block', 'locations.block')->whereColumn('assigned_peer.lane', 'locations.lane')
            ->whereNotNull('assigned_peer.assigned_customer_id')->where('assigned_peer.assigned_customer_id', '!=', $cage->customer_id);

        return $query->where(fn ($where) => $where->whereNull('locations.block')
            ->orWhere(fn ($floor) => $floor->whereNotExists($conflicts)->whereNotExists($assignedOther)));
    }

    public function assertDestination(Location $location, Cage $cage, string $field, bool $physical = false): void
    {
        if (! $location->acceptsStorage($cage->id)) {
            throw ValidationException::withMessages([$field => 'Penyimpanan rak ditunda. Pilih lokasi lantai.']);
        }
        app(StorageZoneService::class)->assertDestination($location, $cage, $field);
        if (! $location->usesBlockLayout()) {
            return;
        }
        if (! $this->accessibleQuery(Location::whereKey($location->id))->exists()) {
            throw ValidationException::withMessages([$field => 'Petak belakang belum dapat dijangkau. Kosongkan cage di petak depan pada lajur yang sama dan pastikan semua petak depan terdaftar.']);
        }
        if (! $this->compatibleQuery(Location::whereKey($location->id), $cage)->exists()) {
            throw ValidationException::withMessages([$field => 'Satu lajur hanya boleh untuk satu customer dan satu SKU, termasuk antrean peletakan. Pilih lajur lain.']);
        }
        if (! $this->offlineFrontClearQuery(Location::whereKey($location->id), $cage)->exists()) {
            throw ValidationException::withMessages([$field => 'Petak depan sedang dikunci untuk peletakan offline. Tunggu sinkronisasi sebelum menggunakan petak belakang.']);
        }
        if ($physical && ! $this->pendingBackClearQuery(Location::whereKey($location->id), $cage)->exists()) {
            throw ValidationException::withMessages([$field => 'Masih ada cage yang menunggu ditaruh di belakang. Selesaikan peletakan petak belakang sebelum menutup petak depan.']);
        }
    }
}
