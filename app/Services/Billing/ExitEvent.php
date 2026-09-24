<?php

namespace App\Services\Billing;

use Illuminate\Support\Carbon;

/**
 * Satu kejadian "barang keluar" pada sebuah cage: kg yang keluar dan
 * TANGGAL KELUAR-nya (tanggal gate-out, keputusan user -- bukan tanggal pick).
 * Dibangun oleh BillingInputFactory; BillingCalculator hanya melihat data ini.
 */
final class ExitEvent
{
    public function __construct(
        public readonly Carbon $tanggal,
        public readonly float $kg,
        public readonly ?int $movementId = null,
        public readonly ?string $referensi = null,
        /**
         * Sudah ditagih dengan rumus LAMA (satu baris "sepanjang masa simpan"
         * saat keluar, sebelum penagihan per bulan). Kg ini TIDAK ditagih lagi
         * oleh baris bulanan mana pun (dan tidak dibuatkan baris keluar).
         */
        public readonly bool $alreadyBilled = false,
    ) {}
}
