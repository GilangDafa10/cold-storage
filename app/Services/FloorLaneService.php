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
        if (! $cage->putaway_device_id && $this->peers($location)->where('depth', '<', $location->depth)
            ->whereHas('pendingInboundCages', fn ($q) => $q->whereNotNull('putaway_device_id'))->exists()) {
            throw ValidationException::withMessages([$field => 'Petak depan sedang dikunci untuk peletakan offline. Tunggu sinkronisasi sebelum menggunakan petak belakang.']);
        }
        if ($physical && $this->peers($location)->where('depth', '>', $location->depth)
            ->whereHas('pendingInboundCages', fn ($query) => $query->whereKeyNot($cage->id ?? 0))->exists()) {
            throw ValidationException::withMessages([$field => 'Masih ada cage yang menunggu ditaruh di belakang. Selesaikan peletakan petak belakang sebelum menutup petak depan.']);
        }
    }
}
