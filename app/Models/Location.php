<?php

namespace App\Models;

use App\CageStatus;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Location extends Model
{
    use HasFactory;

    protected $fillable = [
        'kode',
        'chamber',
        'baris',
        'level',
        'kapasitas',
        'status',
    ];

    public function cages(): HasMany
    {
        return $this->hasMany(Cage::class);
    }

    /**
     * Cage yang benar-benar "menempati" lokasi ini terhadap kapasitas —
     * definisi kanonik yang sama dipakai `ScanPutaway`/`LocationSuggestionService`
     * (status apa pun selain OUT; PENDING tidak mungkin match karena
     * location_id-nya masih null sebelum putaway). Dipakai laporan Okupansi
     * supaya angkanya taut, bukan hitungan terpisah yang bisa mencong.
     */
    public function occupyingCages(): HasMany
    {
        return $this->cages()->where('status', '!=', CageStatus::OUT);
    }

    /**
     * Ringkasan okupansi keseluruhan — satu sumber kebenaran dipakai
     * bersama oleh `LaporanOkupansi` (tabel per lokasi) dan
     * `OperationalOverviewWidget` (Dashboard, prd.md §5.5 baris
     * "Dashboard": okupansi (%)), supaya angka di kedua tempat itu tidak
     * pernah beda sendiri-sendiri. Cuma lokasi aktif yang dihitung —
     * lokasi nonaktif bukan storage yang benar-benar bisa dipakai, sama
     * seperti `LocationSuggestionService` cuma menyarankan lokasi aktif.
     *
     * @return array{total: int, kosong: int, sebagian: int, penuh: int, persen: float}
     */
    public static function occupancySummary(): array
    {
        $locations = static::query()->where('status', 'aktif')->withCount(['occupyingCages'])->get();

        $totalKapasitas = $locations->sum('kapasitas');
        $totalTerpakai = $locations->sum('occupying_cages_count');

        return [
            'total' => $locations->count(),
            'kosong' => $locations->where('occupying_cages_count', 0)->count(),
            'penuh' => $locations->filter(fn (self $l) => $l->occupying_cages_count >= $l->kapasitas)->count(),
            'sebagian' => $locations->filter(fn (self $l) => $l->occupying_cages_count > 0 && $l->occupying_cages_count < $l->kapasitas)->count(),
            'persen' => $totalKapasitas > 0 ? round(($totalTerpakai / $totalKapasitas) * 100, 1) : 0.0,
        ];
    }

    protected function casts(): array
    {
        return [
            'kapasitas' => 'integer',
        ];
    }
}
