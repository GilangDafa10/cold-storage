<?php

namespace App\Services;

use App\Models\CageAsset;
use App\Models\PalletType;
use App\Models\Setting;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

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

    public function initialInput(?CageAsset $asset, ?PalletType $type = null): ?float
    {
        return Setting::autoFillTare() ? ($asset?->defaultTareKg() ?? ($type ? (float) $type->tare_kg : null)) : null;
    }

    public function warnings(?CageAsset $asset, ?PalletType $type, mixed $tare): array
    {
        if (blank($tare) || ! is_numeric($tare)) {
            return [];
        }
        $tare = (float) $tare;
        $messages = [];
        if ($asset?->individual_tare_kg !== null && round(abs($tare - (float) $asset->individual_tare_kg), 2) > 3) {
            $messages[] = 'Tare cage ini biasanya '.number_format((float) $asset->individual_tare_kg, 2).' kg, yakin '.number_format($tare, 2).' kg?';
        }
        if ($type && (($type->tare_min_kg !== null && $tare < (float) $type->tare_min_kg) || ($type->tare_max_kg !== null && $tare > (float) $type->tare_max_kg))) {
            $messages[] = 'Tare di luar batas wajar jenis palet (min '.($type->tare_min_kg ?? 'belum diatur').', max '.($type->tare_max_kg ?? 'belum diatur').' kg).';
        }

        return $messages;
    }

    /** Called inside the intake transaction, after validation and before creating contents. */
    public function rememberFirstMeasurement(CageAsset $asset, float $tare): void
    {
        if ($asset->individual_tare_kg !== null) {
            return;
        }
        abort_unless(auth()->user()?->is_active && auth()->user()?->role->canAccessBackOffice(), 403);
        validator(['tare' => $tare], ['tare' => 'required|numeric|min:0|max:999999.99|decimal:0,2'])->validate();
        DB::transaction(function () use ($asset, $tare): void {
            $current = CageAsset::whereKey($asset->id)->lockForUpdate()->firstOrFail();
            if ($current->individual_tare_kg !== null) {
                return;
            }
            if ($current->hasActiveContents()) {
                throw ValidationException::withMessages(['tare_kg' => 'Aset sudah terisi. Muat ulang penerimaan.']);
            }
            // One-time initialization is the only Admin exception; normal master edits stay Supervisor-only.
            CageAsset::whereKey($current->id)->whereNull('individual_tare_kg')->update(['individual_tare_kg' => $tare]);
            ActivityLogger::record('cage_asset.tare', 'cage_assets', $current->id, ['cage_code' => $current->kode, 'before_kg' => null, 'after_kg' => $tare, 'source' => 'inbound_first_measurement']);
            $asset->refresh();
        });
    }
}
