<?php

namespace App;

/**
 * Kondisi fisik Cage Asset (revisi A3, K2). Terpisah dari CageStatus (siklus
 * isi) dan dari Tersedia/Terisi (dihitung dari ada-tidaknya isi aktif).
 * Hanya `BAIK` yang boleh dipakai untuk inbound baru.
 */
enum CageAssetKondisi: string
{
    case BAIK = 'baik';
    case RUSAK = 'rusak';
    case PERBAIKAN = 'perbaikan';

    public function label(): string
    {
        return match ($this) {
            self::BAIK => 'Baik',
            self::RUSAK => 'Rusak',
            self::PERBAIKAN => 'Perbaikan',
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::BAIK => 'success',
            self::RUSAK => 'danger',
            self::PERBAIKAN => 'warning',
        };
    }

    /** @return array<string, string> value => label */
    public static function options(): array
    {
        return collect(self::cases())->mapWithKeys(fn (self $k) => [$k->value => $k->label()])->all();
    }
}
