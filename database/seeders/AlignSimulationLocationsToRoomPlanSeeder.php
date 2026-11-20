<?php

namespace Database\Seeders;

use App\CageStatus;
use App\Models\Cage;
use App\Models\Customer;
use App\Models\Location;
use App\Models\User;
use App\Services\ActivityLogger;
use App\Services\FloorLaneService;
use App\Services\StorageZoneService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/** Explicit, reviewed simulation repair. Never included in DatabaseSeeder. */
class AlignSimulationLocationsToRoomPlanSeeder extends Seeder
{
    public function run(array $plan = []): void
    {
        $actor = User::find($plan['actor_id'] ?? null);
        if (! $actor || ! $actor->is_active || $actor->role?->value !== 'supervisor' || empty($plan['changes']) || empty($plan['orphan_before']) || empty($plan['destination_id'])) {
            throw new RuntimeException('Perbaikan simulasi memerlukan rencana yang ditinjau dan supervisor aktif.');
        }
        $previous = auth()->user();
        auth()->setUser($actor);
        try {
            DB::transaction(function () use ($plan): void {
                // Match the operational lock order; all affected references remain in this transaction.
                Customer::orderBy('id')->lockForUpdate()->get();
                $locations = Location::orderBy('id')->lockForUpdate()->get()->keyBy('id');
                $cages = Cage::orderBy('id')->lockForUpdate()->get()->keyBy('id');
                $reason = 'Penataan data simulasi sesuai denah atas persetujuan pemilik, 20 November 2026';
                $changedIds = [];
                foreach ($plan['changes'] as $change) {
                    $location = $locations->get($change['id']);
                    if (! $location || ! $location->usesBlockLayout() || $location->location_type !== 'floor'
                        || ! in_array($location->chamber, ['1', '3', '4', '5'], true)
                        || ! in_array((string) $change['after']['chamber'], ['1', '2', '4', '5'], true)) {
                        throw new RuntimeException('Rencana harus mempertahankan zona Kamar 6–8 dan lokasi lantai.');
                    }
                    $after = Location::normalizeBlockData(Arr::only($change['after'], ['chamber', 'block', 'lane', 'depth', 'location_type']));
                    if ($after['depth'] !== 1) {
                        throw new RuntimeException('Penataan simulasi hanya memakai lajur depan yang belum dipakai.');
                    }
                    $after['legacy_kode'] = $change['before']['legacy_kode'] ?? $change['before']['kode'];
                    $current = $location->getRawOriginal();
                    if (Arr::only($current, array_keys($after)) == $after) {
                        continue; // Reapplying the same reviewed plan is a no-op.
                    }
                    if ($current != $change['before']) {
                        throw new RuntimeException('Lokasi berubah sejak rencana disiapkan: '.$location->id);
                    }
                    if ($locations->contains(fn ($other) => $other->id !== $location->id
                        && (in_array($after['kode'], [$other->kode, $other->legacy_kode], true)
                            || ($other->chamber === $after['chamber'] && $other->block === $after['block'] && $other->lane === $after['lane'])))) {
                        throw new RuntimeException('Kode atau lajur tujuan sudah digunakan: '.$after['kode']);
                    }
                    if ($cages->contains(fn ($cage) => $cage->putaway_device_id && in_array($location->id, [$cage->location_id, $cage->planned_location_id], true))) {
                        throw new RuntimeException('Lokasi sedang dikunci perangkat peletakan.');
                    }
                    // Geometry stays immutable in normal UI; this approved maintenance keeps IDs/FKs.
                    DB::table('locations')->where('id', $location->id)->update($after);
                    DB::table('cages')->where('planned_location_id', $location->id)->where(fn ($query) => $query
                        ->whereNull('planned_location_code')->orWhere('planned_location_code', '!=', $after['kode']))->update([
                            'planned_location_code' => $after['kode'], 'label_revision' => DB::raw('label_revision + 1'),
                        ]);
                    $location->setRawAttributes(array_merge($current, $after), true);
                    $changedIds[] = $location->id;
                    ActivityLogger::record('location.map', 'locations', $location->id, compact('reason') + ['before' => $current, 'after' => $after]);
                }
                $zones = app(StorageZoneService::class);
                $rules = $zones->rules(true);
                foreach (Cage::with('product')->where(fn ($query) => $query->whereIn('location_id', $changedIds)
                    ->orWhereIn('planned_location_id', $changedIds))->get() as $cargo) {
                    foreach (array_unique(array_filter([$cargo->location_id, $cargo->planned_location_id])) as $id) {
                        if (in_array($id, $changedIds, true) && ! $zones->matches($cargo->product, $rules[$locations[$id]->chamber] ?? null)) {
                            throw new RuntimeException('Zona tujuan tidak sesuai produk cage '.$cargo->id);
                        }
                    }
                }
                $before = $plan['orphan_before'];
                $cage = $cages->get($before['id']);
                $destination = $locations->get($plan['destination_id']);
                if (! $cage || ! $destination) {
                    throw new RuntimeException('Cage atau tujuan rekonsiliasi tidak ditemukan.');
                }
                if ($cage->location_id === $destination->id && $cage->stack_position === 1) {
                    return;
                }
                if ($cage->getRawOriginal() != $before || $cage->status !== CageStatus::STORED || $cage->location_id
                    || $cage->planned_location_id || $cage->stack_position || $cage->return_pending_at || $cage->in_transit_at || $cage->putaway_device_id) {
                    throw new RuntimeException('Kondisi cage berubah sejak rencana rekonsiliasi.');
                }
                if (! $destination->canReceive($cage->id) || ! $destination->allowsCustomer((int) $cage->customer_id)
                    || $destination->committedCageCount() !== 0 || ! $destination->usesBlockLayout() || $destination->depth !== 1) {
                    throw new RuntimeException('Tujuan rekonsiliasi harus kosong, dapat diakses dan sesuai customer.');
                }
                app(FloorLaneService::class)->assertDestination($destination, $cage, 'location_id', physical: true);
                $cage->update(['location_id' => $destination->id, 'stack_position' => 1]);
                ActivityLogger::record('cage.update', 'cages', $cage->id, compact('reason') + [
                    'repair' => 'stored_without_location', 'before' => $before,
                    'after' => ['location_id' => $destination->id, 'location_code' => $destination->kode, 'stack_position' => 1],
                ]);
            });
        } finally {
            $previous ? auth()->setUser($previous) : auth()->forgetUser();
        }
    }
}
