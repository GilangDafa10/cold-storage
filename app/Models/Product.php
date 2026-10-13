<?php

namespace App\Models;

use App\FifoMode;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Product extends Model
{
    use HasFactory;

    protected $fillable = [
        'customer_id',
        'kode',
        'deskripsi',
        'brand',
        'tipe',
        'berat_per_dus',
        'uom',
        'pallet_denomination',
        'fifo_mode',
    ];

    protected function casts(): array
    {
        return [
            'berat_per_dus' => 'decimal:2',
            'pallet_denomination' => 'integer',
            'fifo_mode' => FifoMode::class,
        ];
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }
}
