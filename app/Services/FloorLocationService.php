<?php

namespace App\Services;

use App\CageStatus;
use App\Models\ActivityLog;
use App\Models\Cage;
use App\Models\CageLocationMovement;
use App\Models\Location;
use App\Models\Pick;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class FloorLocationService
{
    /** Availability snapshot for the picker; guards are checked again when selecting and saving. */
    public function destinationAvailability(Collection $locations, ?Cage $cage): array
    {
        if ($locations->isEmpty()) {
            return [];
        }
        $ids = $locations->pluck('id')->all();
        $query = fn () => Location::whereIn('id', $ids);
        $lanes = app(FloorLaneService::class);
        $accessible = $lanes->accessibleQuery($query())->pluck('id')->flip();
        $claims = $query()->whereHas('pendingInboundCages', fn ($query) => $query->whereNotNull('putaway_device_id'))->pluck('id')->flip();
        $compatible = $cage ? $lanes->compatibleQuery($query(), $cage)->pluck('id')->flip() : null;
        $laneLabels = $cage ? $lanes->conflictLabels(array_diff($ids, $compatible->keys()->all()), $cage) : collect();
        $frontClear = $cage ? $lanes->offlineFrontClearQuery($query(), $cage)->pluck('id')->flip() : null;
        $backClear = $cage ? $lanes->pendingBackClearQuery($query(), $cage)->pluck('id')->flip() : null;
        $rearFirst = $cage ? $lanes->rearFirstQuery($query(), $cage)->pluck('id')->flip() : null;
        $zones = app(StorageZoneService::class);
        $zoneAllowed = $cage ? $zones->compatibleQuery($query(), $cage, $zones->rules(true))->pluck('id')->flip() : null;

        return $locations->mapWithKeys(function (Location $location) use ($cage, $accessible, $claims, $laneLabels, $frontClear, $backClear, $rearFirst, $zoneAllowed): array {
            [$state, $reason, $label] = match (true) {
                $cage && $location->id === $cage->location_id => ['source', 'Lokasi asal cage.', null],
                $location->status === 'blocked' => ['blocked', 'Lokasi diblokir.', null],
                $location->isFull($location->committedStackHeight()) => ['full', 'Kapasitas lokasi sudah penuh atau dipesan.', null],
                $claims->has($location->id) => ['unavailable', 'Lokasi sedang dikunci untuk peletakan offline. Tunggu sinkronisasi.', 'Menunggu sinkronisasi PDA'],
                ! $accessible->has($location->id) => ['unavailable', 'Akses belakang terhalang atau petak depan belum lengkap.', 'Akses depan belum tersedia'],
                $frontClear && ! $frontClear->has($location->id) => ['unavailable', 'Petak depan sedang dikunci untuk peletakan offline. Tunggu sinkronisasi.', 'Petak depan dikunci PDA'],
                $laneLabels->has($location->id) => ['unavailable', 'Lajur harus berisi satu customer dan satu SKU dengan selisih tanggal masuk maksimal 7 hari, termasuk antrean peletakan.', $laneLabels[$location->id]],
                $backClear && ! $backClear->has($location->id) => ['unavailable', 'Selesaikan peletakan petak belakang terlebih dahulu.', 'Petak belakang menunggu peletakan'],
                $zoneAllowed && ! $zoneAllowed->has($location->id) => ['unavailable', 'Kamar ini tidak sesuai zona penyimpanan barang.', 'Zona penyimpanan berbeda'],
                $rearFirst && ! $rearFirst->has($location->id) => ['unavailable', 'Isi petak belakang terlebih dahulu.', 'Isi petak belakang dulu'],
                default => ['available', null, null],
            };
            if ($state === 'available' && $cage) {
                try {
                    $location->assertCageWeight($cage, 'destinationId');
                } catch (ValidationException $error) {
                    $state = 'unavailable';
                    $reason = $error->validator->errors()->first();
                }
            }

            return [$location->id => ['state' => $state, 'reason' => $reason, 'short_reason' => $label ?? $reason]];
        })->all();
    }

    public function assertMoveDestination(Location $destination, Cage $cage): void
    {
        $destination->assertCageWeight($cage, 'destinationId');
        app(FloorLaneService::class)->assertDestination($destination, $cage, 'destinationId', physical: true);
        if ($destination->id === $cage->location_id || $destination->kolom === null || ! $destination->canReceive()) {
            throw ValidationException::withMessages(['destinationId' => 'Tujuan harus sudah dipetakan, berbeda, dapat digunakan dan belum penuh.']);
        }
        if (! $destination->allowsCustomer((int) $cage->customer_id)) {
            throw ValidationException::withMessages(['destinationId' => 'Lokasi ini khusus customer lain. Pilih petak lain.']);
        }
    }

    public function nextPosition(Location $location): int
    {
        if ($location->isRackSlot()) {
            return 1;
        }
        return $location->occupiedStackHeight() + 1;
    }

    public function placementInProgressMessage(Cage $cage): string
    {
        $name = $cage->putawayUser?->name ?? 'operator lain';

        return "Cage {$cage->cage_id} sedang diproses oleh {$name}.";
    }

    public function placementCompletedMessage(Cage $cage): string
    {
        $placement = ActivityLog::with('user')->where('tabel', 'cages')->where('record_id', $cage->id)
            ->where('aksi', 'putaway.scan')->latest('id')->first();
        $name = $placement?->metadata['actor']['name'] ?? $placement?->user?->name;

        return filled($name)
            ? "Cage {$cage->cage_id} sudah diproses oleh {$name}."
            : "Peletakan cage {$cage->cage_id} sudah dikonfirmasi (status: {$cage->status->label()}).";
    }

    public function place(int $cageId, int $locationId, User $user, ?string $reason = null, ?string $claimToken = null, ?CarbonInterface $occurredAt = null): Cage
    {
        abort_unless($user->canWorkRoom(), 403);
        $context = Cage::findOrFail($cageId);
        $customerId = $context->customer_id;

        return app(StockReservationService::class)->run($customerId, function () use ($cageId, $locationId, $reason, $context, $user, $claimToken, $occurredAt) {
            $locations = app(FloorLaneService::class)->lockLocations([$locationId, $context->planned_location_id]);
            $location = $locations->get($locationId);
            if (! $location) {
                throw new \RuntimeException('location-full');
            }
            $cage = Cage::whereKey($cageId)->lockForUpdate()->firstOrFail();
            if ($cage->putaway_claim_token && ((int) $cage->putaway_user_id !== $user->id || $cage->putaway_claim_token !== $claimToken)) {
                throw new \RuntimeException('putaway-claimed');
            }
            if ($cage->status !== CageStatus::PENDING && ! ($cage->status === CageStatus::PARTIAL && $cage->return_pending_at)) {
                throw new \RuntimeException('already-processed');
            }
            $location->assertCageWeight($cage, 'scannedLocationId');
            app(FloorLaneService::class)->assertDestination($location, $cage, 'scannedLocationId', physical: true);
            if (! $location->canReceive($cage->id)) {
                throw new \RuntimeException('location-full');
            }
            if (! $location->allowsCustomer((int) $cage->customer_id)) {
                throw ValidationException::withMessages(['scannedLocationId' => 'Lokasi ini khusus customer lain. Pilih petak lain.']);
            }
            $mixing = $location->mixingWarning($cage);
            if ($mixing || ($cage->planned_location_id && $cage->planned_location_id !== $location->id)) {
                validator(['reason' => $reason], ['reason' => ['required', 'string', 'min:5', 'max:1000']], [
                    'reason.required' => $mixing ?? 'Isi alasan jika lokasi aktual berbeda dari label.',
                ])->validate();
            }
            $cage->update(['status' => $cage->return_pending_at ? CageStatus::PARTIAL : CageStatus::STORED, 'return_pending_at' => null, 'putaway_user_id' => null, 'putaway_claim_token' => null, 'putaway_claimed_at' => null, 'putaway_device_id' => null, 'putaway_snapshot_hash' => null, 'location_id' => $location->id, 'stack_position' => $this->nextPosition($location), 'placed_at' => $occurredAt ?? now()]);
            app(CageCodeGenerator::class)->assign($cage);
            $cage->inboundOrder?->syncStatusFromCages();
            ActivityLogger::record('putaway.scan', 'cages', $cage->id, [
                'cage_code' => $cage->cage_id,
                'location_code' => $location->kode,
                'reason' => $reason,
                'mixed_storage' => $mixing !== null,
            ]);

            return $cage->fresh();
        });
    }

    public function map(Location $location, string $room, int $row, int $column, User $user): Location
    {
        abort_unless($user->role->canAccessBackOffice(), 403);
        validator(['room' => $room, 'row' => $row, 'column' => $column], ['room' => ['required', 'regex:'.Location::ROOM_NUMBER_PATTERN, 'max:50'], 'row' => 'required|integer|min:1|max:99', 'column' => 'required|integer|min:1|max:99'])->validate();

        return DB::transaction(function () use ($location, $room, $row, $column) {
            $location = Location::whereKey($location->id)->lockForUpdate()->firstOrFail();
            if ($location->kolom !== null) {
                throw ValidationException::withMessages(['row' => 'Lokasi ini sudah dipetakan; koordinat tidak dapat diubah.']);
            }
            $code = Location::composeKode($room, $row, $column);
            if (Location::whereKeyNot($location->id)->where(fn ($q) => $q->where('kode', $code)->orWhere('legacy_kode', $code))->exists()) {
                throw ValidationException::withMessages(['row' => 'Koordinat sudah dipakai lokasi lain.']);
            }
            $location->update(['legacy_kode' => $location->kode, 'kode' => $code, 'chamber' => $room, 'baris' => sprintf('%02d', $row), 'kolom' => $column]);
            ActivityLogger::record('location.map', 'locations', $location->id);

            return $location;
        });
    }

    public function move(Cage $context, Location $destination, User $user, string $reason, ?int $expectedLocationId = null): CageLocationMovement
    {
        abort_unless($user->canWorkRoom(), 403);
        if (mb_strlen(trim($reason)) < 5 || mb_strlen($reason) > 1000) {
            throw ValidationException::withMessages(['reason' => 'Isi alasan perpindahan minimal 5 dan maksimal 1000 karakter.']);
        }
        $expectedLocationId ??= $context->location_id;

        return app(StockReservationService::class)->run($context->customer_id, function () use ($context, $destination, $user, $reason, $expectedLocationId) {
            $locations = app(FloorLaneService::class)->lockLocations([$context->location_id, $destination->id]);
            $cage = Cage::whereKey($context->id)->lockForUpdate()->firstOrFail();
            $to = $locations->get($destination->id);
            if ($cage->location_id !== $expectedLocationId || ! in_array($cage->status, [CageStatus::STORED, CageStatus::PARTIAL], true)) {
                throw ValidationException::withMessages(['cageId' => 'Lokasi/status cage berubah. Muat ulang dan pilih cage kembali.']);
            }
            if (! $to) {
                throw ValidationException::withMessages(['destinationId' => 'Tujuan harus sudah dipetakan, berbeda, dapat digunakan dan belum penuh.']);
            }
            $this->assertMoveDestination($to, $cage);
            $mixing = $to->mixingWarning($cage);
            $access = app(StackAccessibilityService::class);
            if (! $access->isAccessible($cage, $access->buildStacks(collect([$cage])))) {
                throw ValidationException::withMessages(['cageId' => 'Cage masih terhalang tumpukan atau petak depan. Kosongkan jalur dan pindahkan cage penghalang terlebih dahulu.']);
            }
            if (Pick::where('cage_id', $cage->id)->whereNull('picked_at')->exists()) {
                throw ValidationException::withMessages(['cageId' => 'Cage sedang dialokasikan untuk pengambilan. Selesaikan atau batalkan alokasi terlebih dahulu.']);
            }
            $position = $this->nextPosition($to);
            $movement = CageLocationMovement::create(['cage_id' => $cage->id, 'from_location_id' => $cage->location_id, 'to_location_id' => $to->id, 'from_position' => $cage->stack_position, 'to_position' => $position, 'user_id' => $user->id, 'reason' => trim($reason)]);
            $cage->update(['location_id' => $to->id, 'stack_position' => $position, 'placed_at' => now()]);
            ActivityLogger::record('location.move', 'cage_location_movements', $movement->id, ['mixed_storage' => $mixing !== null, 'reason' => trim($reason)]);

            return $movement;
        });
    }
}
