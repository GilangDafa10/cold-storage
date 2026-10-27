<?php

namespace App\Models;

use App\CageStatus;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Location extends Model
{
    use HasFactory;

    protected static function booted(): void
    {
        static::saving(function (self $location): void {
            if (! $location->isDirty('kapasitas')) {
                return;
            }
            $occupied = $location->exists ? $location->committedCageCount() : 0;
            validator(['kapasitas' => $location->getAttributes()['kapasitas'] ?? null], [
                'kapasitas' => ['nullable', 'integer', 'min:'.max(1, $occupied)],
            ], [
                'kapasitas.integer' => 'Kapasitas harus berupa jumlah cage bulat.',
                'kapasitas.min' => $occupied > 0
                    ? "Kapasitas tidak boleh kurang dari {$occupied} cage yang menempati atau menunggu peletakan di lokasi ini."
                    : 'Kapasitas minimal 1 cage.',
            ])->validate();
        });
    }

    protected $fillable = [
        'kode',
        'chamber',
        'baris',
        'level',
        'kolom',
        'legacy_kode',
        'kapasitas',
        'status',
    ];

    /** Titik lantai Kamar–Baris–Kolom; level ditentukan oleh tumpukan cage. */
    public const KODE_PATTERN = '/^[A-Z0-9]+-\d{2}-\d{2}$/';

    public const ROOM_NUMBER_PATTERN = '/^[1-9][0-9]*$/';

    public static function composeKode(string $kamar, int|string $baris, int|string $kolom): string
    {
        return sprintf('%s-%02d-%02d', strtoupper(trim($kamar)), (int) $baris, (int) $kolom);
    }

    /** Barcode label lama tetap valid setelah kamar A/B/C dinomori 1/2/3. */
    public static function findByBarcode(string $barcode): ?self
    {
        $location = static::where(fn ($q) => $q->where('kode', $barcode)->orWhere('legacy_kode', $barcode))->first();
        if ($location) {
            return $location;
        }
        if (preg_match('/^([ABC])(-\d{2}-\d{2})$/', $barcode, $parts)) {
            $code = ['A' => '1', 'B' => '2', 'C' => '3'][$parts[1]].$parts[2];

            return static::where('kode', $code)->first();
        }

        return null;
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
            ->orderBy('kolom')->orderByRaw('LENGTH(level)')->orderBy('level')->orderBy('id');
    }

    /**
     * Revisi A2 (K1): kapasitas NULL = tidak dibatasi. SATU sumber kebenaran
     * -- JANGAN bandingkan `$x >= $location->kapasitas` langsung di tempat
     * lain: di PHP `3 >= null` bernilai TRUE (lokasi tanpa batas dianggap
     * penuh), di SQL `count < NULL` bernilai NULL (lokasi hilang dari
     * filter). Gagalnya diam-diam, makanya semua titik wajib lewat sini.
     */
    public function isUnlimited(): bool
    {
        return $this->kapasitas === null;
    }

    public function isFull(?int $occupied): bool
    {
        $occupied ??= $this->occupyingCages()->count();

        return $this->kapasitas !== null && $occupied >= $this->kapasitas;
    }

    /** Sisa slot; null = tidak dibatasi. */
    public function sisaKapasitas(?int $occupied): ?int
    {
        $occupied ??= $this->occupyingCages()->count();

        return $this->kapasitas === null ? null : max(0, $this->kapasitas - $occupied);
    }

    /** Persen terpakai (bilangan bulat); null = tidak dihitung (tanpa batas / kapasitas 0). */
    public function persenOkupansi(?int $occupied): ?int
    {
        $occupied ??= $this->occupyingCages()->count();

        return ($this->kapasitas === null || $this->kapasitas <= 0)
            ? null
            : (int) round(($occupied / $this->kapasitas) * 100);
    }

    /** SQL: subquery jumlah cage yang menempati (status STORED/PARTIAL), untuk scope di bawah. */
    private static function occupiedSql(): string
    {
        return "(select count(*) from cages where cages.location_id = locations.id and cages.status IN ('STORED', 'PARTIAL'))";
    }

    /** Lokasi yang masih bisa menerima cage: tanpa batas ATAU jumlah < kapasitas. */
    public function scopeHasRoom($query, ?int $exceptCageId = null): void
    {
        $pending = "(select count(*) from cages where cages.planned_location_id = locations.id and cages.status = 'PENDING'".($exceptCageId ? ' and cages.id <> ?' : '').')';
        $query->where(function ($q) use ($pending, $exceptCageId) {
            $q->whereNull('locations.kapasitas')
                ->orWhereRaw(self::occupiedSql().' + '.$pending.' < locations.kapasitas', $exceptCageId ? [$exceptCageId] : []);
        });
    }

    /** Kebalikan hasRoom: berkapasitas angka DAN sudah penuh (tanpa batas tidak pernah penuh). */
    public function scopeIsFull($query): void
    {
        $query->whereNotNull('locations.kapasitas')
            ->whereRaw(self::occupiedSql().' >= locations.kapasitas');
    }

    public function cages(): HasMany
    {
        return $this->hasMany(Cage::class);
    }

    /**
     * Cage yang benar-benar "menempati" lokasi ini terhadap kapasitas —
     * definisi kanonik yang sama dipakai `ScanPutaway`/`LocationSuggestionService`
     * (status STORED/PARTIAL; PENDING tidak mungkin match karena
     * location_id-nya masih null sebelum putaway). Dipakai laporan Okupansi
     * supaya angkanya taut, bukan hitungan terpisah yang bisa mencong.
     */
    public function occupyingCages(): HasMany
    {
        return $this->cages()->whereIn('status', [CageStatus::STORED, CageStatus::PARTIAL]);
    }

    public function pendingInboundCages(): HasMany
    {
        return $this->hasMany(Cage::class, 'planned_location_id')->where('status', CageStatus::PENDING);
    }

    public function committedCageCount(?int $exceptCageId = null): int
    {
        return $this->occupyingCages()->count() + $this->pendingInboundCages()
            ->when($exceptCageId, fn ($q) => $q->whereKeyNot($exceptCageId))->count();
    }

    public function canReceive(?int $exceptCageId = null): bool
    {
        return $this->status !== 'blocked' && ! $this->isFull($this->committedCageCount($exceptCageId));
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

        // Lokasi tanpa batas (kapasitas NULL) tidak pernah "penuh" dan
        // KELUAR dari persen: baik kapasitasnya (penyebut) maupun cage di
        // dalamnya (pembilang) -- kalau pembilang tetap dihitung, persen
        // bisa lebih dari 100%.
        $berBatas = $locations->filter(fn (self $l) => ! $l->isUnlimited());
        $totalKapasitas = $berBatas->sum('kapasitas');
        $totalTerpakai = $berBatas->sum('occupying_cages_count');

        return [
            'total' => $locations->count(),
            'kosong' => $locations->where('occupying_cages_count', 0)->count(),
            'penuh' => $locations->filter(fn (self $l) => $l->isFull($l->occupying_cages_count))->count(),
            'sebagian' => $locations->filter(fn (self $l) => $l->occupying_cages_count > 0 && ! $l->isFull($l->occupying_cages_count))->count(),
            'persen' => $totalKapasitas > 0 ? round(($totalTerpakai / $totalKapasitas) * 100, 1) : 0.0,
        ];
    }

    protected function casts(): array
    {
        return [
            'kapasitas' => 'integer',
            'kolom' => 'integer',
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

        return $this->isFull($occupied) ? 'terisi' : 'kosong';
    }

    public static function occupancyStatusLabel(string $status): string
    {
        return match ($status) {
            'kosong' => 'Kosong',
            'terisi' => 'Terisi',
            'blocked' => 'Tidak Dapat Digunakan',
            default => $status,
        };
    }
}
