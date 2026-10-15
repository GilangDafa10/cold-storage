<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Validation\ValidationException;

class OutboundLine extends Model
{
    use HasFactory;

    protected static function booted(): void
    {
        $guard = function (OutboundLine $line): void {
            $ids = array_filter([$line->outbound_id, $line->getRawOriginal('outbound_id')]);
            if (OutboundOrder::whereIn('id', $ids)->whereHas('picks', fn ($query) => $query->whereNotNull('picked_at'))->exists()) {
                throw ValidationException::withMessages(['data.lines' => OutboundOrder::STOCK_LOCK_MESSAGE]);
            }
        };
        static::creating($guard);
        static::deleting($guard);
        static::updating(function (OutboundLine $line) use ($guard) {
            if ($line->isDirty(['outbound_id', 'product_id', 'qty_diminta', 'uom'])) {
                $guard($line);
            }
        });
    }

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
