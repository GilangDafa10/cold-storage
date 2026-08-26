<?php

namespace App;

/**
 * Tiga metode tagih per prd.md §5.6 — jangan tambah nilai baru tanpa
 * persetujuan (sama semangatnya dengan RULES.md §7 untuk CageStatus).
 */
enum RateCardMethod: string
{
    case PER_PALET_PERIODE = 'per_palet_periode';
    case PER_KG_HARI = 'per_kg_hari';
    case PER_KG_PERIODE = 'per_kg_periode';

    public function label(): string
    {
        return match ($this) {
            self::PER_PALET_PERIODE => 'Per Palet / Periode 30 Hari',
            self::PER_KG_HARI => 'Per Kg / Hari',
            self::PER_KG_PERIODE => 'Per Kg / Periode 30 Hari',
        };
    }
}
