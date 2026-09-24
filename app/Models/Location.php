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

    /**
     * Format kode lokasi dua tingkat Kamar -> Level (revisi P2-5, spek 4.4):
     * "4K-L1". `baris` tidak dipakai lagi untuk lokasi baru (kolom dibiarkan
     * nullable supaya data lama aman). Lokasi lama ("A-01-1") tidak
     * dimigrasi -- barcode rak fisiknya sudah terpasang.
     */
    public const KODE_PATTERN = '/^[A-Z0-9]+-L\d+$/';

    public static function composeKode(string $kamar, int|string $level): string
    {
        return strtoupper(trim($kamar)).'-L'.(int) $level;
    }

    /**
     * Urutan alami kamar -> baris -> level. Kolom-kolom ini string, jadi
     * ORDER BY biasa mengurutkan "10" sebelum "2" (dan "10K" sebelum "4K"):
     * panjang dulu, baru nilainya -- benar untuk angka tanpa nol di depan
     * dan aman untuk nilai non-angka (tidak di-CAST, tidak error di Postgres).
     */
    public function scopeNaturalOrder($query): void
    {
        $query->orderByRaw('LENGTH(chamber)')->orderBy('chamber')
            ->orderByRaw('LENGTH(baris)')->orderBy('baris')
            ->orderByRaw('LENGTH(level)')->orderBy('level');
    }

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
     * pernah beda sendiri-sendiri. Cuma lokasi normal (bukan blocked) yang
     * dihitung — lokasi blocked bukan storage yang benar-benar bisa
     * dipakai, sama seperti `LocationSuggestionService` yang mengecualikan
     * lokasi blocked dari saran.
     *
     * @return array{total: int, kosong: int, sebagian: int, penuh: int, persen: float}
     */
    public static function occupancySummary(): array
    {
        $locations = static::query()->where('status', '!=', 'blocked')->withCount(['occupyingCages'])->get();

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

    /**
     * Review #1 D-6 (2026-08-31): Master Lokasi dulu cuma tampilkan status
     * mentah "aktif"/"nonaktif" untuk SEMUA baris, tidak membedakan lokasi
     * yang kosong dari yang sedang penuh — prd.md §4.4 minta tiga state:
     * kosong / terisi / blocked. Dua yang pertama BUKAN field manual,
     * mereka dihitung dari okupansi cage sungguhan supaya tidak pernah bisa
     * mencong dari data asli (dibanding kalau disimpan manual dan lupa
     * di-update). `blocked` (dari kolom `status`) tetap satu-satunya bit
     * manual — dipakai untuk lokasi rusak/maintenance yang sengaja
     * dikecualikan dari saran putaway, terlepas dari terisi atau tidak.
     *
     * Pakai `occupying_cages_count` kalau sudah di-eager-load (withCount),
     * fallback query relasi langsung kalau belum — supaya method ini aman
     * dipanggil di konteks mana pun tanpa mewajibkan caller eager-load dulu.
     */
    public function occupancyStatus(): string
    {
        if ($this->status === 'blocked') {
            return 'blocked';
        }

        $occupied = $this->occupying_cages_count ?? $this->occupyingCages()->count();

        return $occupied >= $this->kapasitas ? 'terisi' : 'kosong';
    }

    public static function occupancyStatusLabel(string $status): string
    {
        return match ($status) {
            'kosong' => 'Kosong',
            'terisi' => 'Terisi',
            'blocked' => 'Blocked',
            default => $status,
        };
    }
}
