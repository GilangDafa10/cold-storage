<?php

namespace App\Models;

use App\FifoMode;
use App\Services\MasterDataIdentity;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Product extends Model
{
    use HasFactory;

    protected static function booted(): void
    {
        static::saving(function (Product $product): void {
            if (! $product->exists || $product->isDirty(['customer_id', 'kode'])) {
                MasterDataIdentity::validateSku((int) $product->customer_id, $product->kode, $product->id);
                $product->sku_identity = MasterDataIdentity::sku($product->kode);
            }
        });
    }

    protected $fillable = [
        'is_temporary',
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
            'is_temporary' => 'boolean',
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
