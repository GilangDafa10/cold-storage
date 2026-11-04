<?php

namespace App\Models;

use App\UserRole;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Log aktivitas (prd.md §2/§3.1/§7: "siapa input/scan apa, kapan"). Baris
 * ditulis lewat App\Services\ActivityLogger::record(), jangan create()
 * langsung di controller/page supaya format `aksi`/`tabel` tetap konsisten
 * — lihat komentar di service itu.
 */
class ActivityLog extends Model
{
    /**
     * Append-only — tidak pernah di-update setelah ditulis, dan kolom
     * waktunya `waktu` (sesuai skema literal prd.md §7), bukan
     * created_at/updated_at standar Eloquent.
     */
    public $timestamps = false;

    protected $fillable = [
        'user_id',
        'aksi',
        'tabel',
        'record_id',
        'waktu',
        'metadata',
    ];

    protected function casts(): array
    {
        return [
            'waktu' => 'datetime',
            'metadata' => 'array',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function actorLabel(): string
    {
        if ($this->user) {
            return $this->user->name;
        }
        $actor = $this->metadata['actor'] ?? [];

        return match ($actor['type'] ?? null) {
            'system' => 'Sistem',
            'user' => ($actor['name'] ?? 'Pengguna').' (akun dihapus)',
            default => 'Pelaku tidak tercatat',
        };
    }

    public function actorRole(): ?UserRole
    {
        return $this->user?->role ?? UserRole::tryFrom($this->metadata['actor']['role'] ?? '');
    }
}
