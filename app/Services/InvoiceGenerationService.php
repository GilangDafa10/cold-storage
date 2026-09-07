<?php

namespace App\Services;

use App\Models\BillingPeriod;
use App\Models\Cage;
use App\Models\Customer;
use App\Models\Invoice;
use App\Models\RateCard;
use App\Models\StockMovement;
use App\RateCardMethod;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * "Generate Invoice Bulanan" (screen 18, prd.md §5.6): tarik semua stock
 * customer, hitung otomatis per metode tagih. Satu customer bisa
 * menghasilkan >1 invoice kalau rate_cards-nya campur beberapa metode
 * (jarang, tapi didukung -- prd.md tidak melarang).
 *
 * Idempoten per periode/movement: billing_periods & stock_movements
 * menandai apa yang SUDAH ditagih (unique constraint + invoice_line_id),
 * jadi generate ulang di hari yang sama tidak menagih dua kali (prd.md
 * §5.6: periode baru tertagih penuh SEKALI, tidak berkali-kali).
 */
class InvoiceGenerationService
{
    public function __construct(protected BillingPeriodCalculator $calc) {}

    /**
     * @return Collection<int, Invoice> invoice baru yang dibuat -- kosong
     *                                  kalau tidak ada yang perlu ditagih (semua periode/movement
     *                                  yang berlaku sudah ditagih sebelumnya).
     */
    public function generateForCustomer(Customer $customer, ?Carbon $asOf = null): Collection
    {
        $asOf = ($asOf ?? now())->copy()->startOfDay();
        $rateCardsByMetode = $customer->rateCards()->get()->groupBy('metode');
        $invoices = collect();

        foreach ($rateCardsByMetode as $metode => $rateCards) {
            $plan = match ($metode) {
                RateCardMethod::PER_PALET_PERIODE->value => $this->planPeriodeLines($customer, $rateCards, $asOf, perKg: false),
                RateCardMethod::PER_KG_PERIODE->value => $this->planPeriodeLines($customer, $rateCards, $asOf, perKg: true),
                RateCardMethod::PER_KG_HARI->value => $this->planPerKgHariLines($customer, $rateCards, $asOf),
                default => collect(),
            };

            if ($plan->isEmpty()) {
                continue;
            }

            $invoices->push($this->createInvoiceFromPlan($customer, $metode, $plan, $asOf));
        }

        return $invoices;
    }

    /**
     * Cari rate card yang berlaku untuk cage tertentu: override per-produk
     * menang atas yang berlaku semua produk (product_id null) — prd.md §5.1.
     */
    protected function findRateCard(Collection $rateCards, Cage $cage): ?RateCard
    {
        return $rateCards->first(fn (RateCard $rc) => $rc->product_id === $cage->product_id)
            ?? $rateCards->first(fn (RateCard $rc) => $rc->product_id === null);
    }

    /**
     * Rencana baris untuk per_palet_periode & per_kg_periode -- keduanya
     * berbasis periode 30 hari, beda cuma di dasar hitung (flat vs × berat).
     * Semua cage milik customer diikutkan TANPA filter status: cage yang
     * sudah OUT tetap terus jalan periodenya sampai periode-nya sendiri
     * berhenti dihitung (prd.md §5.6 -- tidak ada aturan "berhenti nagih
     * begitu cage keluar", justru sebaliknya, keluar di tengah periode
     * tetap ditagih penuh tanpa refund).
     */
    protected function planPeriodeLines(Customer $customer, Collection $rateCards, Carbon $asOf, bool $perKg): Collection
    {
        $lines = collect();

        foreach (Cage::where('customer_id', $customer->id)->with('product')->get() as $cage) {
            $rateCard = $this->findRateCard($rateCards, $cage);

            if (! $rateCard) {
                continue;
            }

            // Review 2 R4 (2026-09-07): cage yang sudah keluar (tgl_keluar
            // terisi) TIDAK boleh dijadwalkan periode baru yang mulai
            // SETELAH tanggal keluarnya -- kalau dibiarkan pakai $asOf
            // global (mis. "hari ini"), sistem terus membuat
            // billing_periods baru untuk cage yang barangnya sudah tidak
            // ada di gudang. Pakai tgl_keluar sebagai "as of" khusus cage
            // ini (dibatasi tidak boleh lewat $asOf juga, walau harusnya
            // tgl_keluar cage yang sudah OUT selalu <= hari ini). Periode
            // yang SEDANG BERJALAN saat barang keluar tetap ditagih penuh
            // (prd.md §9.1a, tidak ada refund) -- itu tetap kehitung normal
            // karena periodsDueAsOf(tgl_masuk, tgl_keluar) mengembalikan
            // periode itu, bukan periode sebelumnya.
            $effectiveAsOf = $cage->tgl_keluar
                ? Carbon::parse($cage->tgl_keluar)->min($asOf)
                : $asOf;

            $periodsDue = $this->calc->periodsDueAsOf($cage->tgl_masuk, $effectiveAsOf);
            $alreadyBilled = $cage->billingPeriods()->pluck('periode_ke')->all();

            for ($periodeKe = 1; $periodeKe <= $periodsDue; $periodeKe++) {
                if (in_array($periodeKe, $alreadyBilled, true)) {
                    continue;
                }

                $range = $this->calc->periodRange($cage->tgl_masuk, $periodeKe);
                $qty = $perKg ? (float) $cage->net_kg : 1;
                $jumlah = max(round($qty * (float) $rateCard->tarif, 2), (float) $rateCard->minimum);

                $lines->push([
                    'deskripsi' => "Sewa {$cage->cage_id} ({$cage->product->kode}) — Periode {$periodeKe} ({$range['start']->format('d/m/Y')}–{$range['end']->format('d/m/Y')})",
                    'qty' => $qty,
                    'satuan' => $perKg ? 'kg' : 'periode',
                    'tarif' => $rateCard->tarif,
                    'jumlah' => $jumlah,
                    'billing_period' => [
                        'cage_id' => $cage->id,
                        'periode_ke' => $periodeKe,
                        'tgl_mulai' => $range['start'],
                        'tgl_selesai' => $range['end'],
                        'tarif' => $rateCard->tarif,
                    ],
                ]);
            }
        }

        return $lines;
    }

    /**
     * Rencana baris untuk per_kg_hari: satu baris per stock_movement OUT
     * yang belum ditagih (AGENTS-developer-B.md §4 poin 16 — TIDAK
     * diagregasi per cage, satu event pick = satu baris tagihan sendiri).
     */
    protected function planPerKgHariLines(Customer $customer, Collection $rateCards, Carbon $asOf): Collection
    {
        $lines = collect();

        $movements = StockMovement::query()
            ->where('tipe', 'OUT')
            ->whereNull('invoice_line_id')
            ->whereDate('tanggal', '<=', $asOf)
            ->whereHas('cage', fn ($q) => $q->where('customer_id', $customer->id))
            ->with('cage.product')
            ->get();

        foreach ($movements as $movement) {
            $cage = $movement->cage;
            $rateCard = $this->findRateCard($rateCards, $cage);

            if (! $rateCard) {
                continue;
            }

            $hari = $this->calc->daysStored($cage->tgl_masuk, Carbon::parse($movement->tanggal));
            $jumlah = max(round((float) $movement->net_kg * $hari * (float) $rateCard->tarif, 2), (float) $rateCard->minimum);

            $lines->push([
                'deskripsi' => "Keluar {$cage->cage_id} ({$cage->product->kode}) — {$movement->net_kg} kg × {$hari} hari (tgl keluar {$movement->tanggal->format('d/m/Y')})",
                'qty' => (float) $movement->net_kg,
                'satuan' => 'kg',
                'tarif' => $rateCard->tarif,
                'jumlah' => $jumlah,
                'stock_movement_id' => $movement->id,
            ]);
        }

        return $lines;
    }

    protected function createInvoiceFromPlan(Customer $customer, string $metode, Collection $plan, Carbon $asOf): Invoice
    {
        return DB::transaction(function () use ($customer, $metode, $plan, $asOf) {
            $invoice = Invoice::create([
                'customer_id' => $customer->id,
                'periode_awal' => $plan->min(fn ($l) => $l['billing_period']['tgl_mulai'] ?? $asOf),
                'periode_akhir' => $asOf,
                'metode' => $metode,
                'status' => 'draft',
            ]);

            foreach ($plan as $lineData) {
                $line = $invoice->lines()->create([
                    'deskripsi' => $lineData['deskripsi'],
                    'qty' => $lineData['qty'],
                    'satuan' => $lineData['satuan'],
                    'tarif' => $lineData['tarif'],
                    'jumlah' => $lineData['jumlah'],
                ]);

                if (isset($lineData['billing_period'])) {
                    BillingPeriod::create([
                        ...$lineData['billing_period'],
                        'invoice_id' => $invoice->id,
                        'status' => 'ditagih',
                    ]);
                }

                if (isset($lineData['stock_movement_id'])) {
                    StockMovement::where('id', $lineData['stock_movement_id'])->update(['invoice_line_id' => $line->id]);
                }
            }

            $invoice->recalculateTotals();

            ActivityLogger::record('invoicing.generate', 'invoices', $invoice->id);

            return $invoice->fresh();
        });
    }
}
