<?php

namespace Database\Seeders;

use App\Models\Location;
use App\Models\Setting;
use App\Services\ActivityLogger;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/** Explicitly authorized simulation-only conversion; never part of DatabaseSeeder. */
class NormalizeSimulationBlockLocationsSeeder extends Seeder
{
    public function run(): void
    {
        DB::transaction(function (): void {
            $capacity = Setting::lockedMaxStackHeight();
            $locations = Location::orderBy('id')->lockForUpdate()->get();
            $legacy = $locations->filter(fn ($location) => ! $location->usesBlockLayout() && ! $location->isRackSlot());
            $usedCodes = $locations->flatMap(fn ($location) => [$location->kode, $location->legacy_kode])->filter()->flip();
            $changes = [];
            foreach ($legacy->groupBy('chamber') as $room => $roomLocations) {
                $occupiedBlocks = $locations->where('chamber', (string) $room)->pluck('block')->filter()->all();
                $blocks = array_values(array_diff(str_split('ABCDEFGHJKLMNPQRSTUVWXYZ'), $occupiedBlocks));
                foreach ($roomLocations->groupBy('baris')->sortKeys(SORT_NATURAL) as $rowLocations) {
                    foreach ($rowLocations->sortBy('kolom')->chunk(50) as $chunk) {
                        $block = array_shift($blocks);
                        if ($block === null) {
                            throw new RuntimeException('Tidak cukup blok kosong di Kamar '.$room.'.');
                        }
                        foreach ($chunk->values() as $index => $location) {
                            // Separate front lanes preserve accessibility and do not couple existing stock.
                            $after = Location::normalizeBlockData([
                                'chamber' => (string) $room, 'block' => $block,
                                'lane' => $index + 1, 'depth' => 1, 'location_type' => 'floor', 'kapasitas' => $capacity,
                            ]);
                            if ($location->location_type !== 'floor' && $location->committedStackHeight() > $capacity) {
                                throw new RuntimeException("Tumpukan dan antrean di {$location->kode} melebihi kapasitas petak lantai {$capacity}.");
                            }
                            if (isset($usedCodes[$after['kode']])) {
                                throw new RuntimeException('Kode atau barcode sudah dipakai: '.$after['kode']);
                            }
                            $usedCodes[$after['kode']] = true;
                            $after['legacy_kode'] = $location->legacy_kode ?? $location->kode;
                            $changes[] = ['id' => $location->id, 'before' => $location->getRawOriginal(), 'after' => $after];
                        }
                    }
                }
            }
            foreach ($changes as $change) {
                // Geometry is immutable in normal UI. This explicit simulation migration is atomic,
                // audited and preserves IDs, stock balances and all foreign-key references.
                DB::table('locations')->where('id', $change['id'])->update($change['after']);
                DB::table('cages')->where('planned_location_id', $change['id'])->update([
                    'planned_location_code' => $change['after']['kode'],
                    'label_revision' => DB::raw('label_revision + 1'),
                ]);
                ActivityLogger::record('location.map', 'locations', $change['id'], [
                    'reason' => 'Penyeragaman lokasi simulasi ke denah blok atas arahan pemilik, 20 November 2026',
                    'before' => $change['before'], 'after' => $change['after'],
                ]);
            }
            $this->command?->info(count($changes).' lokasi simulasi disesuaikan ke format blok.');
        });
    }
}
