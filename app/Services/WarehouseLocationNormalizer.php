<?php

namespace App\Services;

use App\Models\Location;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class WarehouseLocationNormalizer
{
    /** Keep location IDs, cage references and existing numbered coordinates intact. */
    public function run(bool $apply = false, int $capacity = 10): array
    {
        validator(['capacity' => $capacity], ['capacity' => 'required|integer|between:10,12'])->validate();

        return DB::transaction(function () use ($apply, $capacity) {
            $all = Location::orderBy('id')->lockForUpdate()->get();
            $used = [];
            $codeOwners = [];
            foreach ($all as $location) {
                foreach (array_filter([$location->kode, $location->legacy_kode]) as $code) {
                    $codeOwners[$code] = $location->id;
                }
                if (preg_match('/^[1-9][0-9]*$/', $location->chamber) && $location->baris > 0 && $location->kolom > 0) {
                    $key = $location->chamber.':'.(int) $location->baris.':'.$location->kolom;
                    if (isset($used[$key])) {
                        throw ValidationException::withMessages(['locations' => 'Koordinat lokasi bernomor ganda: '.$key]);
                    }
                    $used[$key] = true;
                }
            }
            $demoOffsets = [];
            $changes = [];
            // Existing numbered points take priority; old uncharted points follow,
            // then demo grids are appended after the occupied administrative rows.
            $ordered = $all->sortBy(fn ($l) => preg_match('/^[1-9][0-9]*$/', $l->chamber) ? 0 : (str_starts_with($l->chamber, 'DMO') ? 2 : 1));
            foreach ($ordered as $location) {
                $room = match (strtoupper($location->chamber)) {
                    'A', 'DMO1' => '1', 'B', 'DMO2' => '2', 'C', 'TEST', 'DMO3' => '3',
                    default => $location->chamber,
                };
                if (! preg_match(Location::ROOM_NUMBER_PATTERN, $room)) {
                    throw ValidationException::withMessages(['locations' => 'Kamar belum memiliki pemetaan: '.$location->chamber]);
                }
                $row = (int) $location->baris;
                $column = (int) $location->kolom;
                $keep = $room === $location->chamber && $row > 0 && $column > 0;
                if (! $keep) {
                    $row = max(1, $row);
                    $column = max(1, $column);
                    if (str_starts_with($location->chamber, 'DMO')) {
                        $demoOffsets[$location->chamber] ??= collect(array_keys($used))
                            ->filter(fn ($key) => str_starts_with($key, $room.':'))
                            ->map(fn ($key) => (int) explode(':', $key)[1])->max() ?? 0;
                        $row += $demoOffsets[$location->chamber];
                    }
                    while (isset($used[$room.':'.$row.':'.$column])
                        || (($codeOwners[Location::composeKode($room, $row, $column)] ?? $location->id) !== $location->id)) {
                        if (++$column > 99) {
                            $column = 1;
                            $row++;
                        }
                        if ($row > 99) {
                            throw ValidationException::withMessages(['locations' => 'Koordinat melebihi batas 99 baris.']);
                        }
                    }
                }
                $code = Location::composeKode($room, $row, $column);
                if (($codeOwners[$code] ?? $location->id) !== $location->id) {
                    throw ValidationException::withMessages(['locations' => 'Kode/barcode sudah dipakai: '.$code]);
                }
                if ($code !== $location->kode && filled($location->legacy_kode) && $location->legacy_kode !== $location->kode) {
                    throw ValidationException::withMessages(['locations' => 'Lokasi memiliki lebih dari satu barcode lama: '.$location->kode]);
                }
                $occupied = $location->occupyingCages()->count();
                $targetCapacity = max($capacity, $occupied, min(12, (int) $location->kapasitas));
                if ($targetCapacity > 12) {
                    throw ValidationException::withMessages(['locations' => 'Lokasi berisi lebih dari 12 cage: '.$location->kode]);
                }
                $before = $location->only(['kode', 'chamber', 'baris', 'kolom', 'kapasitas', 'legacy_kode']);
                $location->fill(['kode' => $code, 'chamber' => $room, 'baris' => sprintf('%02d', $row), 'kolom' => $column,
                    'kapasitas' => $targetCapacity,
                    'legacy_kode' => $code === $before['kode'] ? $location->legacy_kode : $before['kode']]);
                $used[$room.':'.$row.':'.$column] = true;
                $codeOwners[$code] = $location->id;
                if (! $location->isDirty()) {
                    continue;
                }
                $changes[] = ['id' => $location->id, 'before' => $before, 'after' => $location->only(array_keys($before))];
                if ($apply) {
                    $location->save();
                    ActivityLogger::record('location.map', 'locations', $location->id);
                }
            }

            return $changes;
        });
    }
}
