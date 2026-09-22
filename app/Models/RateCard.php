<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class RateCard extends Model
{
    protected $fillable = [
        'customer_id',
        'product_id',
        'pricing_type_id',
        'tarif',
        'minimum',
        'biaya_handling',
    ];

    protected function casts(): array
    {
        return [
            'tarif' => 'decimal:2',
            'minimum' => 'decimal:2',
            'biaya_handling' => 'decimal:2',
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
