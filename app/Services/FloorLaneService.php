<?php

namespace App\Services;

use App\Models\Cage;
use App\Models\Location;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Floor access uses persisted lane/depth, independently of barcode spelling. */
class FloorLaneService
{
    private const FIFO_SPAN_DAYS = 7;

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
        $claim = DB::table('locations as claim_front')->selectRaw('1')
            ->whereColumn('claim_front.chamber', 'locations.chamber')->whereColumn('claim_front.block', 'locations.block')
            ->whereColumn('claim_front.lane', 'locations.lane')->whereColumn('claim_front.depth', '<', 'locations.depth')
            ->whereExists(fn ($cargo) => $cargo->selectRaw('1')->from('cages as offline_cargo')
                ->whereColumn('offline_cargo.planned_location_id', 'claim_front.id')->whereNotNull('offline_cargo.putaway_device_id')
                ->where(fn ($active) => $active->where('offline_cargo.status', 'PENDING')->orWhereNotNull('offline_cargo.return_pending_at')->orWhereNotNull('offline_cargo.in_transit_at')));

        return $query->where(function ($allowed) use ($claim, $cage) {
            $allowed->whereNotExists($claim);
            if ($cage->putaway_claim_token && $cage->putaway_device_id && $cage->planned_location_id) {
                $allowed->orWhere('locations.id', $cage->planned_location_id);
            }
        });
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

    /** Leave the approach clear while a usable rear cell still has space for this cage. */
    public function rearFirstQuery(Builder $query, Cage $cage): Builder
    {
        // The paired cells share the same customer, SKU, FIFO, and room zoning rules.
        $frontsWithUsableRear = Location::query()->select('front_cell.id')
            ->join('locations as front_cell', function ($join) {
                $join->on('front_cell.chamber', '=', 'locations.chamber')
                    ->on('front_cell.block', '=', 'locations.block')
                    ->on('front_cell.lane', '=', 'locations.lane')
                    ->on('front_cell.depth', '<', 'locations.depth');
            })
            ->where('locations.location_type', 'floor')->where('locations.status', '!=', 'blocked')
            ->withSpareCapacity($cage->id, $cage->location_id ? $cage->id : null)->accessibleFromAisle();
        if ($cage->product?->is_temporary) {
            $otherCages = fn ($q) => $q->whereKeyNot($cage->id ?? 0);
            $frontsWithUsableRear->whereDoesntHave('occupyingCages', $otherCages)->whereDoesntHave('pendingInboundCages', $otherCages);
        }

        return $query->where(function ($allowed) use ($frontsWithUsableRear, $cage) {
            $allowed->whereNotIn('locations.id', $frontsWithUsableRear);
            // A prepared device may already have physically placed its cage offline.
            if ($cage->putaway_claim_token && $cage->putaway_device_id && $cage->planned_location_id) {
                $allowed->orWhere('locations.id', $cage->planned_location_id);
            }
        });
    }

    /** After waiting for a lane lock, InnoDB's earlier snapshot may still show the rear as full. */
    public function needsRearPlacement(Location $front, Cage $cage): bool
    {
        if (! $front->usesBlockLayout() || $front->depth !== 1 || ($cage->putaway_claim_token && $cage->putaway_device_id && $front->id === $cage->planned_location_id)) {
            return false;
        }
        if (! DB::transactionLevel() || ! in_array(DB::connection()->getDriverName(), ['mysql', 'mariadb'], true)) {
            return ! $this->rearFirstQuery(Location::whereKey($front->id), $cage)->exists();
        }

        $rear = $this->peers($front)->where('depth', 2)->where('status', '!=', 'blocked')->sharedLock()->first();
        if (! $rear || $front->occupyingCages()->sharedLock()->first(['id'])) {
            return false;
        }
        $stock = $rear->occupyingCages()->whereKeyNot($cage->id ?? 0)->sharedLock()->get(['id', 'stack_position']);
        $pending = $rear->pendingInboundCages()->whereKeyNot($cage->id ?? 0)->sharedLock()->get(['id']);
        $rear->setRelation('occupyingCages', $stock);

        return ! $rear->isFull($rear->occupiedStackHeight() + $pending->count())
            && (! $cage->product?->is_temporary || ($stock->isEmpty() && $pending->isEmpty()));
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

    /** Include occupied cells and live reservations at any depth in the lane. */
    private function laneStock(Cage $cage): QueryBuilder
    {
        return DB::table('locations as peer')->join('cages as cargo', function ($join) {
            $join->on(fn ($physical) => $physical->on('cargo.location_id', '=', 'peer.id')
                ->whereIn('cargo.status', ['STORED', 'PARTIAL']))
                ->orOn(fn ($planned) => $planned->on('cargo.planned_location_id', '=', 'peer.id')
                    ->where(fn ($active) => $active->where('cargo.status', 'PENDING')
                        ->orWhereNotNull('cargo.return_pending_at')->orWhereNotNull('cargo.in_transit_at')));
        })->where('cargo.id', '!=', $cage->id ?? 0);
    }

    /** The complete span includes both the arriving cage and the existing extremes. */
    private function conflictingStock(QueryBuilder $stock, Cage $cage): QueryBuilder
    {
        $days = self::FIFO_SPAN_DAYS;
        $arrival = $cage->tgl_masuk ?? today();
        $span = match (DB::connection()->getDriverName()) {
            'sqlite' => 'julianday(max(cargo.tgl_masuk)) - julianday(min(cargo.tgl_masuk))',
            'pgsql' => 'max(cargo.tgl_masuk) - min(cargo.tgl_masuk)',
            default => 'datediff(max(cargo.tgl_masuk), min(cargo.tgl_masuk))',
        };

        return $stock->selectRaw('count(*)')
            ->havingRaw('min(cargo.customer_id) <> ? or max(cargo.customer_id) <> ?', [(int) $cage->customer_id, (int) $cage->customer_id])
            ->orHavingRaw('min(cargo.product_id) <> ? or max(cargo.product_id) <> ?', [(int) $cage->product_id, (int) $cage->product_id])
            ->orHavingRaw('date(min(cargo.tgl_masuk)) < ? or date(max(cargo.tgl_masuk)) > ?', [
                $arrival->copy()->subDays($days)->toDateString(), $arrival->copy()->addDays($days)->toDateString(),
            ])->orHavingRaw("($span) > ?", [$days]);
    }

    public function compatibleQuery(Builder $query, Cage $cage): Builder
    {
        $stock = $this->laneStock($cage)
            ->whereColumn('peer.chamber', 'locations.chamber')->whereColumn('peer.block', 'locations.block')
            ->whereColumn('peer.lane', 'locations.lane');
        $assignedOther = DB::table('locations as assigned_peer')->selectRaw('1')->whereColumn('assigned_peer.chamber', 'locations.chamber')
            ->whereColumn('assigned_peer.block', 'locations.block')->whereColumn('assigned_peer.lane', 'locations.lane')
            ->whereNotNull('assigned_peer.assigned_customer_id')->where('assigned_peer.assigned_customer_id', '!=', $cage->customer_id);

        return $query->where(fn ($where) => $where->whereNull('locations.block')->orWhere('locations.location_type', '!=', 'floor')
            ->orWhere(fn ($floor) => $floor->whereNotExists($this->conflictingStock($stock, $cage))->whereNotExists($assignedOther)));
    }

    /** Describe lanes already rejected by compatibleQuery, including stock in the other cell. */
    public function conflictLabels(array $destinationIds, Cage $cage): Collection
    {
        if (! $destinationIds) {
            return collect();
        }

        $stock = $this->laneStock($cage)->join('locations as destination', function ($join) {
            $join->on('destination.chamber', '=', 'peer.chamber')->on('destination.block', '=', 'peer.block')
                ->on('destination.lane', '=', 'peer.lane');
        })->whereIntegerInRaw('destination.id', $destinationIds)->groupBy('destination.id')
            ->select('destination.id')
            ->selectRaw('min(cargo.customer_id) as first_customer, max(cargo.customer_id) as last_customer')
            ->selectRaw('min(cargo.product_id) as first_product, max(cargo.product_id) as last_product')
            ->selectRaw('min(cargo.tgl_masuk) as earliest, max(cargo.tgl_masuk) as latest')->get();

        $arrival = ($cage->tgl_masuk ?? today())->toImmutable()->startOfDay();
        // An incompatible lane can also be dedicated to another customer, including when empty.
        $labels = collect(array_fill_keys($destinationIds, 'Lajur khusus pelanggan lain'));
        foreach ($stock as $row) {
            $first = $arrival->min(CarbonImmutable::parse($row->earliest)->startOfDay());
            $last = $arrival->max(CarbonImmutable::parse($row->latest)->startOfDay());
            $days = (int) $first->diffInDays($last);
            $labels[$row->id] = match (true) {
                (int) $row->first_customer !== (int) $cage->customer_id || (int) $row->last_customer !== (int) $cage->customer_id => 'Pelanggan berbeda',
                (int) $row->first_product !== (int) $cage->product_id || (int) $row->last_product !== (int) $cage->product_id => 'SKU berbeda',
                $days > self::FIFO_SPAN_DAYS => "Selisih {$days} hari · maks. ".self::FIFO_SPAN_DAYS,
                default => $labels[$row->id],
            };
        }

        return $labels;
    }

    public function acceptsLaneContents(Location $location, Cage $cage): bool
    {
        if (! $location->usesBlockLayout()) {
            return true;
        }
        if (DB::transactionLevel() && in_array(DB::connection()->getDriverName(), ['mysql', 'mariadb'], true)) {
            // On InnoDB the lane lock may have waited after an earlier snapshot.
            // Use current reads for both assignments and the rows entering the aggregate.
            $cells = $this->peers($location)->orderBy('id')->sharedLock()->get(['id', 'assigned_customer_id']);
            if ($cells->contains(fn ($cell) => ! $cell->allowsCustomer((int) $cage->customer_id))) {
                return false;
            }
            $stock = $this->laneStock($cage)->whereIntegerInRaw('peer.id', $cells->modelKeys())
                ->select(['cargo.customer_id', 'cargo.product_id', 'cargo.tgl_masuk'])->sharedLock();

            return ! $this->conflictingStock(DB::query()->fromSub($stock, 'cargo'), $cage)->exists();
        }

        return $this->compatibleQuery(Location::whereKey($location->id), $cage)->exists();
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
        if (! $this->acceptsLaneContents($location, $cage)) {
            throw ValidationException::withMessages([$field => 'Satu lajur hanya boleh untuk satu customer dan satu SKU. Selisih tanggal masuk seluruh cage (termasuk antrean peletakan) maksimal 7 hari. Pilih lajur lain.']);
        }
        if (! $this->offlineFrontClearQuery(Location::whereKey($location->id), $cage)->exists()) {
            throw ValidationException::withMessages([$field => 'Petak depan sedang dikunci untuk peletakan offline. Tunggu sinkronisasi sebelum menggunakan petak belakang.']);
        }
        if ($physical && ! $this->pendingBackClearQuery(Location::whereKey($location->id), $cage)->exists()) {
            throw ValidationException::withMessages([$field => 'Masih ada cage yang menunggu ditaruh di belakang. Selesaikan peletakan petak belakang sebelum menutup petak depan.']);
        }
        if ($this->needsRearPlacement($location, $cage)) {
            throw ValidationException::withMessages([$field => 'Isi petak belakang terlebih dahulu.']);
        }
    }
}
