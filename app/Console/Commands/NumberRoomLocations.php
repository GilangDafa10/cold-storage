<?php

namespace App\Console\Commands;

use App\Models\Cage;
use App\Models\CageLocationMovement;
use App\Models\Location;
use App\Services\ActivityLogger;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class NumberRoomLocations extends Command
{
    protected $signature = 'locations:number-rooms {--apply : Terapkan perubahan} {--delete-room-four : Hapus lokasi kosong Kamar 4 tanpa referensi}';

    protected $description = 'Ganti kamar A/B/C menjadi 1/2/3 dan hapus lokasi Kamar 4 bila diminta';

    public function handle(): int
    {
        try {
            $changes = DB::transaction(function (): array {
                $all = Location::orderBy('id')->lockForUpdate()->get();
                $deleted = $this->option('delete-room-four') ? $all->filter(fn ($l) => in_array($l->chamber, ['4', '4K'], true)) : collect();
                $ids = $deleted->pluck('id');
                if ($ids->isNotEmpty() && (Cage::whereIn('location_id', $ids)->exists() || CageLocationMovement::whereIn('from_location_id', $ids)->orWhereIn('to_location_id', $ids)->exists())) {
                    throw new RuntimeException('Kamar 4 masih memiliki referensi cage/riwayat perpindahan. Tidak ada perubahan diterapkan.');
                }
                $changes = [];
                foreach ($all->whereIn('chamber', ['A', 'B', 'C']) as $location) {
                    if ($location->baris < 1 || $location->kolom < 1) {
                        throw new RuntimeException("Koordinat {$location->kode} belum lengkap.");
                    }
                    $room = ['A' => '1', 'B' => '2', 'C' => '3'][$location->chamber];
                    $code = Location::composeKode($room, $location->baris, $location->kolom);
                    if ($all->contains(fn ($other) => $other->id !== $location->id && ($other->kode === $code || $other->legacy_kode === $code))) {
                        throw new RuntimeException("Kode {$code} sudah dipakai.");
                    }
                    $changes[] = ['Ubah', $location->id, $location->kode, $code];
                    if ($this->option('apply')) {
                        $location->update(['chamber' => $room, 'kode' => $code, 'legacy_kode' => $location->legacy_kode ?? $location->kode]);
                        ActivityLogger::record('location.map', 'locations', $location->id);
                    }
                }
                foreach ($deleted as $location) {
                    $changes[] = ['Hapus', $location->id, $location->kode, '—'];
                    if ($this->option('apply')) {
                        ActivityLogger::record('location.delete', 'locations', $location->id);
                        $location->delete();
                    }
                }

                return $changes;
            });
        } catch (RuntimeException $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        }
        $this->table(['Tindakan', 'ID', 'Kode lama', 'Kode baru'], $changes);
        $this->info(count($changes).' perubahan '.($this->option('apply') ? 'diterapkan.' : 'dalam pratinjau; gunakan --apply untuk menerapkan.'));

        return self::SUCCESS;
    }
}
