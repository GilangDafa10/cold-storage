<?php

namespace App\Services;

use App\Models\Location;
use Illuminate\Support\Facades\DB;

/**
 * Generate massal lokasi (revisi P2-6, spek 4.4): pilih kamar + jumlah
 * level, sistem membuat semua kode "4K-L1 ... 4K-Lx" sekaligus. IDEMPOTEN:
 * kode yang sudah ada dilewati (tidak error, tidak diubah). Sengaja TIDAK
 * memakai lockForUpdate + agregat (Postgres menolak kombinasi itu, lihat
 * CageAssetIdGenerator) -- cukup insertOrIgnore di atas unique index `kode`.
 */
class LocationBatchGenerator
{
    /** @return array{created: int, skipped: int, kode: array<int, string>} */
    public function generate(string $kamar, int $jumlahLevel, ?int $kapasitas = null): array
    {
        $kamar = strtoupper(trim($kamar));

        if (! preg_match('/^[A-Z0-9]+$/', $kamar)) {
            throw new \InvalidArgumentException('Kode kamar hanya boleh huruf besar dan angka (contoh: 4K).');
        }

        if ($jumlahLevel < 1 || ($kapasitas !== null && $kapasitas < 1)) {
            throw new \InvalidArgumentException('Jumlah level dan kapasitas (bila diisi) minimal 1.');
        }

        return DB::transaction(function () use ($kamar, $jumlahLevel, $kapasitas) {
            $semua = collect(range(1, $jumlahLevel))->mapWithKeys(fn (int $l) => [Location::composeKode($kamar, $l) => $l]);
            $ada = Location::whereIn('kode', $semua->keys())->pluck('kode')->all();
            $baru = $semua->reject(fn ($l, $kode) => in_array($kode, $ada, true));

            $now = now();
            Location::query()->insertOrIgnore($baru->map(fn (int $level, string $kode) => [
                'kode' => $kode, 'chamber' => $kamar, 'level' => (string) $level,
                'kapasitas' => $kapasitas, 'status' => 'normal',
                'created_at' => $now, 'updated_at' => $now,
            ])->values()->all());

            return ['created' => $baru->count(), 'skipped' => count($ada), 'kode' => $baru->keys()->all()];
        });
    }
}
