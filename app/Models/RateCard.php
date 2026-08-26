<?php

namespace App\Models;

use App\RateCardMethod;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class RateCard extends Model
{
    protected $fillable = [
        'customer_id',
        'product_id',
        'metode',
        'tarif',
        'minimum',
        'biaya_handling',
    ];

    protected function casts(): array
    {
        return [
            'metode' => RateCardMethod::class,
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
}
