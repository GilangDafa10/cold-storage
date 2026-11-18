<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Master Pricing Type (revisi P0 Item 4) — pengganti enum tetap
 * App\RateCardMethod. `billing_basis` cuma dua nilai (period_based |
 * per_event_per_day), lihat komentar migration create_pricing_types_table
 * untuk kenapa itu tetap dibatasi walau pricing type-nya sendiri bebas
 * ditambah admin.
 */
class PricingType extends Model
{
    /** Basis yang berlaku untuk penagihan storage (bukan biaya transaksi). */
    public const STORAGE_BASES = ['period_based', 'per_event_per_day'];

    /** Billing C6: basis biaya transaksi + pemicunya. */
    public const BASIS_TRANSACTION = 'transaction';

    public const TRIGGERS = ['inbound', 'outbound', 'handling', 'plug_in', 'overtime', 'sundries'];

    protected static function booted(): void
    {
        static::saving(function (PricingType $type): void {
            if ($type->trigger === 'handling') {
                $type->billing_basis = self::BASIS_TRANSACTION;
                $type->unit = 'KG';
                $type->qty_basis = 'net_kg';
            }
        });
    }

    protected $fillable = [
        'nama',
        'unit',
        'billing_basis',
        'trigger',
        'qty_basis',
        'minimum_hari',
    ];

    public function rateCards(): HasMany
    {
        return $this->hasMany(RateCard::class);
    }
}
