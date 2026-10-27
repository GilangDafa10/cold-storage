<?php

namespace App\Services;

use App\CageStatus;
use App\Models\Cage;
use App\Models\CageLocationMovement;
use App\Models\Location;
use App\Models\Pick;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class FloorLocationService
{
    public function nextPosition(Location $location): int
    {
        $cages = $location->occupyingCages()->get(['stack_position']);

        return max((int) $cages->max('stack_position'), $cages->count()) + 1;
    }

    public function place(int $cageId, int $locationId, User $user, ?string $reason = null): Cage
    {
        abort_unless($user->role->canScanPutaway(), 403);
        $context = Cage::findOrFail($cageId);
        $customerId = $context->customer_id;

        return app(StockReservationService::class)->run($customerId, function () use ($cageId, $locationId, $reason, $context) {
            $locations = Location::whereIn('id', array_filter([$locationId, $context->planned_location_id]))->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            $location = $locations->get($locationId);
            if (! $location) {
                throw new \RuntimeException('location-full');
            }
            $cage = Cage::whereKey($cageId)->lockForUpdate()->firstOrFail();
            if ($cage->status !== CageStatus::PENDING) {
                throw new \RuntimeException('already-processed');
            }
            if (! $location->canReceive($cage->id)) {
                throw new \RuntimeException('location-full');
            }
            if ($cage->planned_location_id && $cage->planned_location_id !== $location->id) {
                validator(['reason' => $reason], ['reason' => ['required', 'string', 'min:5', 'max:1000']], [
                    'reason.required' => 'Isi alasan jika lokasi aktual berbeda dari label.',
                ])->validate();
            }
            $cage->update(['status' => CageStatus::STORED, 'location_id' => $location->id, 'stack_position' => $this->nextPosition($location), 'placed_at' => now()]);
            app(CageCodeGenerator::class)->assign($cage);
            $cage->inboundOrder?->syncStatusFromCages();
            ActivityLogger::record('putaway.scan', 'cages', $cage->id, [
                'cage_code' => $cage->cage_id,
                'location_code' => $location->kode,
                'reason' => $reason,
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
        abort_unless($user->role->canScanPutaway(), 403);
        if (mb_strlen(trim($reason)) < 5 || mb_strlen($reason) > 1000) {
            throw ValidationException::withMessages(['reason' => 'Isi alasan perpindahan minimal 5 dan maksimal 1000 karakter.']);
        }
        $expectedLocationId ??= $context->location_id;

        return app(StockReservationService::class)->run($context->customer_id, function () use ($context, $destination, $user, $reason, $expectedLocationId) {
            $locations = Location::whereIn('id', [$context->location_id, $destination->id])->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            $cage = Cage::whereKey($context->id)->lockForUpdate()->firstOrFail();
            $to = $locations->get($destination->id);
            if ($cage->location_id !== $expectedLocationId || ! in_array($cage->status, [CageStatus::STORED, CageStatus::PARTIAL], true)) {
                throw ValidationException::withMessages(['cageId' => 'Lokasi/status cage berubah. Muat ulang dan pilih cage kembali.']);
            }
            if (! $to || $to->id === $cage->location_id || $to->kolom === null || ! $to->canReceive()) {
                throw ValidationException::withMessages(['destinationId' => 'Tujuan harus sudah dipetakan, berbeda, dapat digunakan dan belum penuh.']);
            }
            $access = app(StackAccessibilityService::class);
            if (! $access->isTop($cage, $access->buildStacks(collect([$cage])))) {
                throw ValidationException::withMessages(['cageId' => 'Cage masih tertutup cage lain. Pindahkan cage paling atas terlebih dahulu.']);
            }
            if (Pick::where('cage_id', $cage->id)->whereNull('picked_at')->exists()) {
                throw ValidationException::withMessages(['cageId' => 'Cage sedang dialokasikan untuk pengambilan. Selesaikan atau batalkan alokasi terlebih dahulu.']);
            }
            $position = $this->nextPosition($to);
            $movement = CageLocationMovement::create(['cage_id' => $cage->id, 'from_location_id' => $cage->location_id, 'to_location_id' => $to->id, 'from_position' => $cage->stack_position, 'to_position' => $position, 'user_id' => $user->id, 'reason' => trim($reason)]);
            $cage->update(['location_id' => $to->id, 'stack_position' => $position, 'placed_at' => now()]);
            ActivityLogger::record('location.move', 'cage_location_movements', $movement->id);

            return $movement;
        });
    }
}
