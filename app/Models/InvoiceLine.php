<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class InvoiceLine extends Model
{
    protected $fillable = [
        'invoice_id',
        'deskripsi',
        'qty',
        'satuan',
        'tarif',
        'jumlah',
    ];

    protected function casts(): array
    {
        return [
            'qty' => 'decimal:2',
            'tarif' => 'decimal:2',
            'jumlah' => 'decimal:2',
        ];
    }

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }
}
