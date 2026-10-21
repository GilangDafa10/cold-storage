<?php

namespace App\Services;

use App\Models\Location;
use Illuminate\Support\Facades\DB;

/** Generate grid kamar–baris–kolom tanpa mengubah titik yang sudah ada. */
class LocationBatchGenerator
{
    /** @return array{created: int, skipped: int, kode: array<int, string>} */
    public function generate(string $kamar, int $jumlahBaris, int $jumlahKolom, ?int $kapasitas = null): array
    {
        $kamar = strtoupper(trim($kamar));
        if (! preg_match(Location::ROOM_NUMBER_PATTERN, $kamar) || strlen($kamar) > 50 || $jumlahBaris < 1 || $jumlahBaris > 99 || $jumlahKolom < 1 || $jumlahKolom > 99 || ($kapasitas !== null && $kapasitas < 1)) {
            throw new \InvalidArgumentException('Isi nomor kamar tanpa awalan huruf, jumlah baris/kolom 1–99, dan kapasitas minimal 1 atau kosong.');
        }

        return DB::transaction(function () use ($kamar, $jumlahBaris, $jumlahKolom, $kapasitas) {
            $rows = [];
            foreach (range(1, $jumlahBaris) as $baris) {
                foreach (range(1, $jumlahKolom) as $kolom) {
                    $rows[] = ['kode' => Location::composeKode($kamar, $baris, $kolom), 'chamber' => $kamar, 'baris' => sprintf('%02d', $baris), 'kolom' => $kolom, 'kapasitas' => $kapasitas, 'status' => 'normal', 'created_at' => now(), 'updated_at' => now()];
                }
            }
            $existing = Location::whereIn('kode', array_column($rows, 'kode'))->pluck('kode')->all();
            $new = array_values(array_filter($rows, fn ($row) => ! in_array($row['kode'], $existing, true)));
            $created = 0;
            foreach (array_chunk($new, 200) as $chunk) {
                $created += Location::query()->insertOrIgnore($chunk);
            }

            return ['created' => $created, 'skipped' => count($rows) - $created, 'kode' => array_column($new, 'kode')];
        });
    }
}
