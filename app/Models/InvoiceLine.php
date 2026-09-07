<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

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

    public function billingPeriod(): HasOne
    {
        return $this->hasOne(BillingPeriod::class);
    }

    public function stockMovement(): HasOne
    {
        return $this->hasOne(StockMovement::class, 'invoice_line_id');
    }

    public function handlingStockMovement(): HasOne
    {
        return $this->hasOne(StockMovement::class, 'handling_invoice_line_id');
    }

    /**
     * Review 2 Y11 (2026-09-07): "Invoice tidak punya link ke cage/movement
     * yang ditagih" -- satu titik untuk resolve cage sumber baris ini,
     * dari 3 kemungkinan asal (baris sewa periode -> billing_period,
     * baris sewa per_kg_hari ATAU baris handling -> stock_movement).
     * Null untuk baris manual (Tambah Baris Manual) -- memang tidak
     * punya sumber cage, itu bukan bug.
     */
    public function sourceCage(): ?Cage
    {
        return $this->billingPeriod?->cage
            ?? $this->stockMovement?->cage
            ?? $this->handlingStockMovement?->cage;
    }
}
