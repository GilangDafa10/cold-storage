<?php

namespace App\Services\Billing;

/**
 * Tarif yang berlaku untuk satu cage pada satu pricing type (hasil resolusi
 * rate card -- override per produk sudah diterapkan oleh pemanggil).
 */
final class BillingRate
{
    public const BASIS_MONTH = 'period_based';

    public const BASIS_DAY = 'per_event_per_day';

    public const BASIS_TRANSACTION = 'transaction';

    public function __construct(
        public readonly string $basis,
        public readonly float $tarif,
        /** Batas bawah NOMINAL per baris (rate_cards.minimum), dipertahankan. */
        public readonly float $minimumNominal = 0.0,
        /** Minimum hari basis harian (pricing_types.minimum_hari); null = 10. */
        public readonly ?int $minimumHari = null,
        /** 'flat' (qty = 1 per cage/bulan) atau 'net_kg'. */
        public readonly string $qtyBasis = 'net_kg',
        public readonly ?int $pricingTypeId = null,
        public readonly string $pricingTypeNama = '',
    ) {}
}
