<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class BillingPeriod extends Model
{
    protected $fillable = [
        'cage_id',
        'periode_ke',
        'tgl_mulai',
        'tgl_selesai',
        'tarif',
        'invoice_id',
        'invoice_line_id',
        'status',
    ];

    protected function casts(): array
    {
        return [
            'tgl_mulai' => 'date',
            'tgl_selesai' => 'date',
            'tarif' => 'decimal:2',
        ];
    }

    public function cage(): BelongsTo
    {
        return $this->belongsTo(Cage::class);
    }

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }
}
