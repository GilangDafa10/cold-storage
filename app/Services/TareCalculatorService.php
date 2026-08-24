<?php

namespace App\Services;

/**
 * Auto-deduct tare saat penimbangan cage (AGENTS-developer-A.md §4.1):
 * net_kg = gross_kg - tare_kg. Dihitung sistem, tidak pernah diinput manual.
 */
class TareCalculatorService
{
    public function netWeight(float $grossKg, float $tareKg): float
    {
        return round(max(0, $grossKg - $tareKg), 2);
    }
}
