<?php

namespace App\Services\Billing;

use Illuminate\Support\Carbon;

/**
 * Masukan murni BillingCalculator untuk SATU cage: tidak ada Eloquent, tidak
 * ada akses DB. `initialKg` = berat bersih saat masuk; kg pada tanggal
 * tertentu dihitung dari initialKg dikurangi semua ExitEvent sampai tanggal
 * itu (bukan dari cage.net_kg terkini, yang berubah tiap partial pick).
 */
final class CageBillingInput
{
    /**
     * @param  array<int, ExitEvent>  $exits
     */
    public function __construct(
        public readonly ?int $cageId,
        public readonly string $palletNo,
        public readonly Carbon $tglMasuk,
        public readonly float $initialKg,
        public readonly array $exits = [],
        public readonly ?Carbon $tglKeluar = null,
        public readonly ?Carbon $cursor = null,
    ) {}

    /** Kg yang masih tersimpan pada akhir hari $date (masuk - semua keluar s.d. $date). */
    public function kgAt(Carbon $date): float
    {
        $keluar = 0.0;

        foreach ($this->exits as $exit) {
            // Kejadian keluar yang sudah ditagih rumus lama dianggap tidak pernah
            // ada di stok pada tanggal mana pun (masa simpannya sudah lunas ditagih).
            if ($exit->alreadyBilled || $exit->tanggal->copy()->startOfDay()->lessThanOrEqualTo($date->copy()->startOfDay())) {
                $keluar += $exit->kg;
            }
        }

        return round(max(0.0, $this->initialKg - $keluar), 2);
    }
}
