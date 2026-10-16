<?php

namespace App\Services\Billing;

use App\CageStatus;
use App\Models\Cage;
use App\Models\Pick;
use App\Models\RateCard;
use App\Models\StockMovement;
use Illuminate\Support\Carbon;

/**
 * Jembatan Eloquent -> masukan murni BillingCalculator (satu-satunya bagian
 * Billing C3 yang membaca DB).
 *
 * Tanggal KELUAR sebuah movement OUT = tanggal GATE-OUT pick-nya (keputusan
 * user), bukan tanggal pick:
 *  - pick sudah gate-out           -> tanggal gate-out
 *  - belum gate-out, cage sudah OUT -> cage.tgl_keluar (pick terakhir cage
 *                                      PARTIAL yang langsung OUT tanpa gate-out)
 *  - belum gate-out, cage belum OUT -> BELUM keluar (masih menempati gudang;
 *                                      tetap terhitung sebagai kg tersimpan)
 *  - movement tanpa rujukan pick    -> tanggal movement (data lama/seeder)
 */
class BillingInputFactory
{
    public function fromCage(Cage $cage): CageBillingInput
    {
        $cage->loadMissing(['cageAsset', 'stockMovements.invoiceLine', 'stockMovements.pickReference.outboundOrder']);

        $movements = $cage->stockMovements->sortBy('id');
        $outs = $movements->where('tipe', 'OUT');

        $exits = [];
        foreach ($outs as $movement) {
            $legacy = $this->billedByLegacyFormula($movement);
            $tanggal = $this->exitDate($cage, $movement);

            // Sudah ditagih rumus LAMA (saat di-pick) tetapi belum gate-out: tetap
            // disertakan sebagai kejadian sudah-ditagih supaya kg-nya tidak dihitung
            // sebagai kg tersimpan (kalau dibuang, kg itu ditagih dua kali).
            if ($tanggal === null && $legacy) {
                $tanggal = Carbon::parse($movement->tanggal)->startOfDay();
            }

            if ($tanggal !== null) {
                $exits[] = new ExitEvent($tanggal, (float) $movement->net_kg, $movement->id, $movement->referenceLabel(), $legacy);
            }
        }

        $in = $movements->firstWhere('tipe', 'IN');
        $initialKg = $in
            ? (float) $in->net_kg
            : (float) $cage->net_kg + (float) $outs->sum('net_kg'); // fallback data tanpa movement IN

        return new CageBillingInput(
            cageId: $cage->id,
            palletNo: (string) $cage->cage_id,
            tglMasuk: Carbon::parse($cage->tgl_masuk)->startOfDay(),
            initialKg: $initialKg,
            exits: $exits,
            tglKeluar: $cage->tgl_keluar ? Carbon::parse($cage->tgl_keluar)->startOfDay() : null,
            cursor: $cage->tgl_tertagih_sampai ? Carbon::parse($cage->tgl_tertagih_sampai)->startOfDay() : null,
        );
    }

    public function rateFrom(RateCard $rateCard): BillingRate
    {
        $type = $rateCard->pricingType;

        return new BillingRate(
            basis: $type->billing_basis,
            tarif: (float) $rateCard->tarif,
            minimumNominal: (float) $rateCard->minimum,
            minimumHari: $type->minimum_hari,
            qtyBasis: $type->qty_basis,
            pricingTypeId: $type->id,
            pricingTypeNama: $type->nama,
        );
    }

    /**
     * Movement OUT yang sudah ditagih rumus lama: baris sewa harian yang
     * menunjuknya TIDAK punya periode_awal (rumus lama = satu baris sepanjang
     * masa simpan; baris per-bulan C3+ selalu mengisi periode_awal).
     */
    protected function billedByLegacyFormula(StockMovement $movement): bool
    {
        if (! $movement->invoice_line_id) {
            return false;
        }

        $movement->loadMissing('invoiceLine');

        return $movement->invoiceLine !== null && $movement->invoiceLine->periode_awal === null;
    }

    /** Jejak read-only untuk investigasi angka preview versus histori/ledger. */
    public function auditMovements(Cage $cage): array
    {
        return $cage->stockMovements()->with('invoiceLine.invoice')->orderBy('id')->get()
            ->map(function (StockMovement $movement) use ($cage): array {
                $pick = $movement->ref_type === 'pick' && $movement->ref_id ? Pick::find($movement->ref_id) : null;

                return [
                    'id' => $movement->id,
                    'tipe' => $movement->tipe,
                    'kg' => (float) $movement->net_kg,
                    'tanggal_movement' => $movement->tanggal?->toDateString(),
                    'ref_type' => $movement->ref_type,
                    'ref_id' => $movement->ref_id,
                    'picked_at' => $pick?->picked_at?->toDateTimeString(),
                    'gateout_at' => $pick?->gateout_at?->toDateTimeString(),
                    'tanggal_keluar_billing' => $movement->tipe === 'OUT' ? $this->exitDate($cage, $movement)?->toDateString() : null,
                    'legacy_billed' => $movement->tipe === 'OUT' && $this->billedByLegacyFormula($movement),
                    'invoice_line_id' => $movement->invoice_line_id,
                    'invoice_no' => $movement->invoiceLine?->invoice?->no,
                    'invoice_status' => $movement->invoiceLine?->invoice?->status,
                    'periode_awal' => $movement->invoiceLine?->periode_awal?->toDateString(),
                ];
            })->all();
    }

    protected function exitDate(Cage $cage, StockMovement $movement): ?Carbon
    {
        if ($movement->ref_type === 'pick' && $movement->ref_id) {
            $movement->loadMissing('pickReference');
            $pick = $movement->pickReference;

            if ($pick?->gateout_at) {
                return Carbon::parse($pick->gateout_at)->startOfDay();
            }

            if ($cage->status === CageStatus::OUT && $cage->tgl_keluar) {
                return Carbon::parse($cage->tgl_keluar)->startOfDay();
            }

            return null;
        }

        return Carbon::parse($movement->tanggal)->startOfDay();
    }
}
