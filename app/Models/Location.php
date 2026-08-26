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

    protected function casts(): array
    {
        return [
            'kapasitas' => 'integer',
        ];
    }
}
