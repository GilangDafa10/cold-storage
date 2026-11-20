<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SundryCharge extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['quantity' => 'decimal:2', 'rate' => 'decimal:2', 'amount' => 'decimal:2',
            'occurred_on' => 'date', 'cancelled_at' => 'datetime'];
    }

    public function inboundOrder(): BelongsTo
    {
        return $this->belongsTo(InboundOrder::class, 'inbound_id');
    }

    public function outboundOrder(): BelongsTo
    {
        return $this->belongsTo(OutboundOrder::class, 'outbound_id');
    }

    public function invoiceLine(): BelongsTo
    {
        return $this->belongsTo(InvoiceLine::class);
    }
}
