<?php

namespace App\Services\Billing;

use Illuminate\Support\Carbon;

/**
 * Satu baris tagihan hasil BillingCalculator (belum disimpan). Kolomnya
 * sejajar dengan kolom terstruktur invoice_lines (Billing C2).
 */
final class BillingLine
{
    public const SEWA_BULAN_PENUH = 'sewa_bulan_penuh';

    public const SEWA_SISA_HARI = 'sewa_sisa_hari';

    public const SEWA_HARIAN = 'sewa_harian';

    public const SEWA_HARIAN_SISA = 'sewa_harian_sisa';

    public function __construct(
        public readonly string $jenisBaris,
        public readonly Carbon $tanggal,
        public readonly Carbon $periodeAwal,
        public readonly Carbon $periodeAkhir,
        public readonly float $kg,
        public readonly ?int $hari,
        public readonly float $qty,
        public readonly string $satuan,
        public readonly float $tarif,
        public readonly float $jumlah,
        public readonly string $deskripsi,
        public readonly ?int $movementId = null,
        public readonly ?string $referensi = null,
        public readonly ?Carbon $newCursor = null,
    ) {}
}
