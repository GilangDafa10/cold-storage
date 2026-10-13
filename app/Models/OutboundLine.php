<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class OutboundLine extends Model
{
    use HasFactory;

    protected $fillable = [
        'outbound_id',
        'product_id',
        'qty_diminta',
        'uom',
        'fifo_warning',
    ];

    protected function casts(): array
    {
        return [
            'qty_diminta' => 'decimal:2',
        ];
    }

    public function outboundOrder(): BelongsTo
    {
        return $this->belongsTo(OutboundOrder::class, 'outbound_id');
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function picks(): HasMany
    {
        return $this->hasMany(Pick::class);
    }
}
