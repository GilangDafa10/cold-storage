<?php

namespace App\Models;

use App\CageAssetKondisi;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Aset cage fisik PERMANEN (revisi P0 Item 1, 2026-09-22) — dipisah dari
 * isi/stok (`Cage`, lihat komentar model itu). Satu baris di sini = satu
 * cage fisik di gudang, dibuat SEKALI (registrasi/generate massal), dipakai
 * ulang lintas banyak siklus inbound-outbound sepanjang umur fisiknya.
 */
class CageAsset extends Model
{
    use HasFactory;

    protected $fillable = [
        'kode',
        'barcode',
        'pallet_type_id',
        'nomor_lama',
        'kondisi',
    ];

    protected $attributes = [
        'kondisi' => 'baik',
    ];

    protected function casts(): array
    {
        return [
            'kondisi' => CageAssetKondisi::class,
        ];
    }

    /**
     * Format Cage ID permanen: {huruf jenis palet}-{4 digit}, mis. "A-0001".
     * Huruf sengaja exclude I/O/Q (tertukar dengan angka 1/0) — divalidasi
     * di sumbernya (PalletTypeResource::letter_prefix), bukan di sini.
     * Dipakai di titik scan untuk langsung tolak format yang tidak cocok
     * (mis. salah scan kode lokasi ke kolom cage) sebelum query ke DB.
     */
    public const KODE_PATTERN = '/^[A-HJ-NP-Z]-\d{4}$/';

    public function palletType(): BelongsTo
    {
        return $this->belongsTo(PalletType::class);
    }

    public function cages(): HasMany
    {
        return $this->hasMany(Cage::class);
    }
}
