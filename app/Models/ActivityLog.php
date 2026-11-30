<?php

namespace App\Models;

use App\Services\ActivityLogger;
use App\UserRole;
use Illuminate\Database\Eloquent\Builder;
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

    public function scopeVisibleTo(Builder $query, ?User $viewer): void
    {
        if ($viewer?->role !== UserRole::SUPERVISOR) {
            $query->where('aksi', '!=', ActivityLogger::QUICK_FIFO_NOTE);
        }
    }

    public function actorLabel(): string
    {
        $actor = $this->metadata['actor'] ?? [];
        if (($actor['type'] ?? null) === 'system') {
            return 'Sistem';
        }
        if (($actor['type'] ?? null) === 'user' && filled($actor['name'] ?? null)) {
            return $actor['name'].($this->user === null ? ' (akun dihapus)' : '');
        }

        return $this->user?->name ?? 'Pelaku tidak tercatat';
    }

    public function actorRole(): ?UserRole
    {
        return UserRole::tryFrom($this->metadata['actor']['role'] ?? '') ?? $this->user?->role;
    }
}
