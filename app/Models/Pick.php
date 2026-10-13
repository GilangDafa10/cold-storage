<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Pick extends Model
{
    use HasFactory;

    protected $fillable = [
        'outbound_id',
        'outbound_line_id',
        'cage_id',
        'dus_rencana',
        'dus_aktual',
        'net_kg_keluar',
        'gross_kg_sisa',
        'net_kg_sisa',
        'picked_by',
        'picked_at',
        'gateout_by',
        'gateout_at',
        'alasan_override',
        'fifo_mode_snapshot',
        'fifo_group_key',
        'fifo_group_label',
        'fifo_selection_reason',
    ];

    protected function casts(): array
    {
        return [
            'net_kg_keluar' => 'decimal:2',
            'gross_kg_sisa' => 'decimal:2',
            'net_kg_sisa' => 'decimal:2',
            'picked_at' => 'datetime',
            'gateout_at' => 'datetime',
        ];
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

    public function gateoutBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'gateout_by');
    }
}
