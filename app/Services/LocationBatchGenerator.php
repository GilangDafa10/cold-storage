<?php

namespace App\Services;

use App\Models\Location;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Buat petak blok atau posisi rak tanpa mengubah lokasi yang sudah ada. */
class LocationBatchGenerator
{
    public function generateBlock(string $room, string $block, int $first, int $last, ?int $capacity = null): array
    {
        validator(compact('first', 'last'), ['first' => 'required|integer|min:1|max:99', 'last' => 'required|integer|min:'.$first.'|max:99'])->validate();
        $rows = [];
        foreach (range($first, $last) as $number) {
            $rows[] = Location::normalizeBlockData(['chamber' => trim($room), 'block' => $block,
                'lane' => (int) ceil($number / 2), 'depth' => $number % 2 ? 1 : 2,
                'kapasitas' => $capacity, 'status' => 'normal']);
        }

        return $this->createMissing($rows);
    }

    public function generateRack(string $room, string $rack, int $columns, int $levels, ?float $maxWeight = null): array
    {
        validator(compact('columns', 'levels'), ['columns' => 'required|integer|min:1|max:99', 'levels' => 'required|integer|min:1|max:99'])->validate();
        $rows = [];
        foreach (range(1, $columns) as $column) {
            foreach (range(1, $levels) as $level) {
                $rows[] = Location::normalizeRackData(['chamber' => trim($room), 'rack_code' => $rack,
                    'rack_column' => $column, 'rack_level' => $level, 'kapasitas' => 1,
                    'max_weight_kg' => $maxWeight, 'status' => $maxWeight === null ? 'blocked' : 'normal']);
            }
        }

        return $this->createMissing($rows);
    }

    private function createMissing(array $rows): array
    {
        return DB::transaction(function () use ($rows): array {
            $codes = [];
            foreach ($rows as $row) {
                $existing = Location::where('kode', $row['kode'])->orWhere('legacy_kode', $row['kode'])->first();
                if ($existing) {
                    foreach (['chamber', 'block', 'lane', 'depth', 'rack_code', 'rack_column', 'rack_level'] as $key) {
                        if ((string) ($row[$key] ?? '') !== (string) $existing->$key) {
                            throw ValidationException::withMessages(['kamar' => 'Kode '.$row['kode'].' sudah dipakai koordinat lain. Tidak ada lokasi yang ditimpa.']);
                        }
                    }

                    continue;
                }
                $codes[] = Location::create($row)->kode;
            }

            return ['created' => count($codes), 'skipped' => count($rows) - count($codes), 'kode' => $codes];
        });
    }
}
