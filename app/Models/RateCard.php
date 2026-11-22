<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class RateCard extends Model
{
    protected static function booted(): void
    {
        static::saving(function (RateCard $card): void {
            validator($card->getAttributes(), [
                'product_id' => ['nullable', Rule::exists('products', 'id')->where('customer_id', $card->customer_id)],
            ], ['product_id.exists' => 'Produk harus milik pelanggan yang dipilih.'])->validate();
            $type = PricingType::find($card->pricing_type_id);
            if ($type?->archived_at && (! $card->exists || $card->isDirty('pricing_type_id'))) {
                throw ValidationException::withMessages(['pricing_type_id' => 'Pilih jenis tarif aktif. Jenis arsip hanya dipertahankan pada tarif yang sudah ada.']);
            }
            if ($type?->billing_basis === PricingType::BASIS_TRANSACTION && in_array($type->trigger, ['inbound', 'outbound'], true)) {
                $card->tarif = 0;
                $card->minimum = 0;
            }
        });
    }

    protected $fillable = [
        'customer_id',
        'product_id',
        'pricing_type_id',
        'tarif',
        'minimum',
    ];

    protected function casts(): array
    {
        return [
            'tarif' => 'decimal:2',
            'minimum' => 'decimal:2',
        ];
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function pricingType(): BelongsTo
    {
        return $this->belongsTo(PricingType::class);
    }
}
