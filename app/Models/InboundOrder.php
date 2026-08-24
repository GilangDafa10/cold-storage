<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class InboundOrder extends Model
{
    use HasFactory;

    protected static function booted(): void
    {
        static::creating(function (InboundOrder $order) {
            if (empty($order->no)) {
                $order->no = static::nextOrderNumber();
            }
        });
    }

    /**
     * Format IN-{YYMMDD}-{urutan 4 digit, reset harian} — konsisten dengan
     * konvensi Cage ID (lihat App\Services\CageIdGenerator & PROGRESS.md
     * Fase 0), tapi murni internal Developer A, tidak ada dependency ke B.
     */
    public static function nextOrderNumber(): string
    {
        $datePart = now()->format('ymd');
        $count = static::where('no', 'like', "IN-{$datePart}-%")->count();
        $sequence = str_pad((string) ($count + 1), 4, '0', STR_PAD_LEFT);

        return "IN-{$datePart}-{$sequence}";
    }

    protected $fillable = [
        'no',
        'customer_id',
        'supplier',
        'tanggal',
        'container_no',
        'asn_no',
        'estimasi_jumlah',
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

    public function cages(): HasMany
    {
        return $this->hasMany(Cage::class, 'inbound_id');
    }
}
