<?php

namespace App\Console\Commands;

use App\Models\Location;
use App\Services\ActivityLogger;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class MapExistingRoomLocations extends Command
{
    protected $signature = 'locations:map-existing-rooms {--apply : Terapkan pemetaan; tanpa opsi ini hanya pratinjau}';

    protected $description = 'Petakan lokasi A/B/C ke Kamar 1/2/3, ubah TEST menjadi C, dan lengkapi koordinat lama';

    public function handle(): int
    {
        try {
            $changes = DB::transaction(function (): array {
                $all = Location::orderBy('id')->lockForUpdate()->get();
                $changes = [];
                foreach (['A', 'B', 'C'] as $room) {
                    $locations = $all->filter(fn ($l) => $l->chamber === $room || ($room === 'C' && $l->chamber === 'TEST'))->sortBy('kode', SORT_NATURAL)->values();
                    $used = [];
                    foreach ($locations as $location) {
                        if ($location->baris > 0 && $location->kolom > 0) {
                            $key = (int) $location->baris.':'.$location->kolom;
                            if (isset($used[$key])) {
                                throw new RuntimeException("Koordinat ganda di kamar {$room}: {$key}");
                            }
                            $used[$key] = true;
                        }
                    }
                    foreach ($locations as $location) {
                        $row = (int) $location->baris;
                        $column = (int) $location->kolom;
                        if ($row < 1 || $column < 1) {
                            $row = 1;
                            $column = 1;
                            while (isset($used[$row.':'.$column])) {
                                if (++$column > 99) {
                                    $column = 1;
                                    $row++;
                                }
                            }
                            if ($row > 99) {
                                throw new RuntimeException('Koordinat melebihi batas 99 baris.');
                            }
                            $used[$row.':'.$column] = true;
                        }
                        $code = Location::composeKode($room, $row, $column);
                        $legacy = $location->legacy_kode;
                        if ($code !== $location->kode) {
                            if ($legacy !== null && $legacy !== $location->kode) {
                                throw new RuntimeException("{$location->kode} memiliki alias lama; perlu penanganan manual agar semua barcode tetap valid.");
                            }
                            $legacy = $location->kode;
                        }
                        if ($all->contains(fn ($other) => $other->id !== $location->id && ($other->kode === $code || $other->legacy_kode === $code))) {
                            throw new RuntimeException("Kode {$code} sudah dipakai lokasi lain.");
                        }
                        $attributes = ['chamber' => $room, 'kode' => $code, 'baris' => sprintf('%02d', $row), 'kolom' => $column, 'legacy_kode' => $legacy];
                        $oldCode = $location->kode;
                        $location->fill($attributes);
                        if (! $location->isDirty()) {
                            continue;
                        }
                        $changes[] = [$location->id, $oldCode, $code, $room, $attributes['baris'], $column];
                        if ($this->option('apply')) {
                            $location->save();
                            ActivityLogger::record('location.map', 'locations', $location->id);
                        }
                    }
                }

                return $changes;
            });
        } catch (RuntimeException $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        }
        $this->table(['ID', 'Kode lama', 'Kode baru', 'Kamar', 'Baris', 'Kolom'], $changes);
        $this->info(count($changes).' lokasi '.($this->option('apply') ? 'diperbarui.' : 'akan diperbarui. Jalankan dengan --apply untuk menerapkan.'));

        return self::SUCCESS;
    }
}
