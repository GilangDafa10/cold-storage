<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Pick extends Model
{
    /** Barang keluar hanya setelah pemuatan/waktu keluar dikonfirmasi. */
    public function scopeExited(Builder $query): void
    {
        $query->whereNotNull('gateout_at');
    }

    public function issues(): HasMany
    {
        return $this->hasMany(PickIssue::class);
    }

    public function latestIssue(): HasOne
    {
        return $this->hasOne(PickIssue::class)->latestOfMany();
    }

    use HasFactory;

    protected $fillable = [
        'outbound_id',
        'outbound_line_id',
        'cage_id',
        'dus_rencana',
        'net_kg_rencana',
        'dus_aktual',
        'net_kg_keluar',
        'gross_kg_sisa',
        'net_kg_sisa',
        'picked_by',
        'picked_at',
        'admin_weighed_at',
        'room_prepared_at',
        'room_prepared_by',
        'source_location_code',
        'source_level',
        'weight_variance_reason',
        'pda_device_id',
        'pda_user_id',
        'pda_claim_token',
        'pda_claimed_at',
        'pda_snapshot_hash',
        'pda_event_id',
        'pda_payload_hash',
        'pda_recorded_at',
        'pda_release_reason',
        'gateout_by',
        'gateout_at',
        'gateout_recorded_at',
        'gateout_reason',
        'gateout_invoice_review',
        'gateout_invoice_reviewed_at',
        'gateout_invoice_reviewed_by',
        'gateout_invoice_review_note',
        'alasan_override',
        'fifo_mode_snapshot',
        'fifo_group_key',
        'fifo_group_label',
        'fifo_selection_reason',
    ];

    protected function casts(): array
    {
        return [
            'net_kg_rencana' => 'decimal:2',
            'net_kg_keluar' => 'decimal:2',
            'gross_kg_sisa' => 'decimal:2',
            'net_kg_sisa' => 'decimal:2',
            'picked_at' => 'datetime',
            'admin_weighed_at' => 'datetime',
            'room_prepared_at' => 'datetime',
            'pda_claimed_at' => 'datetime',
            'pda_recorded_at' => 'datetime',
            'gateout_at' => 'datetime',
            'gateout_recorded_at' => 'datetime',
            'gateout_invoice_review' => 'boolean',
            'gateout_invoice_reviewed_at' => 'datetime',
        ];
    }

    public function workflowLabel(): string
    {
        if ($this->gateout_at) {
            return 'Sudah keluar';
        }
        if ($this->latestIssue && ! $this->latestIssue->resolved_at) {
            return 'Kendala';
        }
        if ($this->admin_weighed_at) {
            return 'Sudah ditimbang · menunggu muat';
        }
        if ($this->outboundOrder->zoned_workflow && ! $this->room_prepared_at) {
            return 'Menunggu Forklift Kamar';
        }
        if ($this->outboundOrder->zoned_workflow && $this->room_prepared_at) {
            $full = $this->isWeightOnly() ? abs((float) $this->net_kg_rencana - (float) $this->cage->net_kg) < .005 : $this->dus_rencana === $this->cage->jumlah_dus_sisa;

            return $full ? 'Siap dimuat di Dock' : 'Menunggu timbang Admin';
        }

        return $this->picked_at ? 'Perlu rekonsiliasi Admin' : ($this->pda_device_id ? 'Disiapkan di PDA' : 'Siap dimuat');
    }

    public function isWeightOnly(): bool
    {
        return $this->dus_rencana === null && $this->net_kg_rencana !== null;
    }

    public function quantityUnit(): string
    {
        return $this->isWeightOnly() ? 'kg' : 'dus';
    }

    public function plannedQuantity(): int|float
    {
        return $this->isWeightOnly() ? (float) $this->net_kg_rencana : (int) $this->dus_rencana;
    }

    public function actualQuantity(): int|float|null
    {
        return $this->isWeightOnly() ? ($this->net_kg_keluar === null ? null : (float) $this->net_kg_keluar) : $this->dus_aktual;
    }

    public function outboundOrder(): BelongsTo
    {
        return $this->belongsTo(OutboundOrder::class, 'outbound_id');
    }

    public function outboundLine(): BelongsTo
    {
        return $this->belongsTo(OutboundLine::class);
    }

    public function cage(): BelongsTo
    {
        return $this->belongsTo(Cage::class);
    }

    public function pickedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'picked_by');
    }

    public function pdaUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'pda_user_id');
    }

    public function gateoutBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'gateout_by');
    }

    public function invoicesForReview(): Collection
    {
        return Invoice::whereHas('lines', fn ($q) => $q->where('cage_id', $this->cage_id)->where('jenis_baris', 'like', 'sewa_%')->where('periode_akhir', '>=', $this->gateout_at?->toDateString()))->get(['id', 'no', 'status']);
    }
}
