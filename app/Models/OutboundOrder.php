<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class OutboundOrder extends Model
{
    use HasFactory;

    protected static function booted(): void
    {
        static::creating(function (OutboundOrder $order) {
            if (empty($order->no)) {
                $order->no = static::nextOrderNumber();
            }
        });
    }

    /**
     * Format OUT-{YYMMDD}-{urutan 4 digit, reset harian} -- konsisten dengan
     * konvensi InboundOrder (IN-...) dan Cage ID.
     */
    public static function nextOrderNumber(): string
    {
        $datePart = now()->format('ymd');
        $count = static::where('no', 'like', "OUT-{$datePart}-%")->count();
        $sequence = str_pad((string) ($count + 1), 4, '0', STR_PAD_LEFT);

        return "OUT-{$datePart}-{$sequence}";
    }

    protected $fillable = [
        'no',
        'customer_id',
        'tanggal',
        'tujuan',
        'no_kendaraan',
        'status',
    ];

    protected function casts(): array
    {
        return [
            'tanggal' => 'date',
        ];
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function lines(): HasMany
    {
        return $this->hasMany(OutboundLine::class, 'outbound_id');
    }

    public function picks(): HasMany
    {
        return $this->hasMany(Pick::class, 'outbound_id');
    }
}
