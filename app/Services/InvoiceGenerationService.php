<?php

namespace App\Services;

use App\Models\BillingPeriod;
use App\Models\Cage;
use App\Models\Customer;
use App\Models\Invoice;
use App\Models\RateCard;
use App\Models\StockMovement;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * "Generate Invoice Bulanan" (screen 18, prd.md §5.6): tarik semua stock
 * customer, hitung otomatis per pricing type.
 *
 * Revisi P0 Item 3 (2026-09-22, disetujui user): pricing type
 * `period_based` (dulu per_palet_periode & per_kg_periode) sekarang
 * DIGABUNG jadi SATU invoice bulanan per customer per bulan kalender,
 * berapa pun jumlah pricing type period_based yang dipakai customer itu
 * -- bukan lagi 1 invoice terpisah per pricing type seperti sebelumnya.
 * Pricing type `per_event_per_day` (dulu per_kg_hari) SENGAJA TETAP
 * terpisah/immediate (1 invoice sendiri per pricing type, seperti
 * perilaku lama) -- prd.md §5.6 memang membedakan "kapan ditagih" antara
 * kedua basis ini (bulanan vs saat barang keluar), keputusan user saat
 * klarifikasi revisi ini eksplisit tidak minta itu ikut digabung.
 *
 * Idempoten per periode/movement: billing_periods & stock_movements
 * menandai apa yang SUDAH ditagih (unique constraint + invoice_line_id),
 * jadi generate ulang tidak menagih dua kali.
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
        $rateCardsByPricingType = $customer->rateCards()->with('pricingType')->get()->groupBy('pricing_type_id');
        $invoices = collect();

        $periodBasedGroups = $rateCardsByPricingType->filter(
            fn (Collection $rateCards) => $rateCards->first()->pricingType->billing_basis === 'period_based'
        );

        // Satu invoice BULANAN gabungan untuk semua pricing type
        // period_based sekaligus -- lihat planCalendarMonthLines().
        if ($periodBasedGroups->isNotEmpty()) {
            $plan = $this->planCalendarMonthLines($customer, $periodBasedGroups, $asOf);
            $plan = $plan->concat($this->planHandlingLines($customer, $periodBasedGroups->flatten(1), $asOf));

            if ($plan->isNotEmpty()) {
                $invoices->push($this->createInvoiceFromPlan($customer, 'Sewa Bulanan', $plan, $asOf));
            }
        }

        // Pricing type per_event_per_day TETAP satu invoice sendiri per
        // pricing type, seperti perilaku lama -- tidak ikut digabung.
        $perEventGroups = $rateCardsByPricingType->diffKeys($periodBasedGroups);

        foreach ($perEventGroups as $rateCards) {
            $pricingType = $rateCards->first()->pricingType;

            $plan = $this->planPerKgHariLines($customer, $rateCards, $asOf);
            $plan = $plan->concat($this->planHandlingLines($customer, $rateCards, $asOf));

            if ($plan->isEmpty()) {
                continue;
            }

            $invoices->push($this->createInvoiceFromPlan($customer, $pricingType->nama, $plan, $asOf));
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
     * Rencana baris untuk SEMUA pricing type period_based sekaligus (dulu
     * per_palet_periode & per_kg_periode, sekarang bisa pricing type
     * apapun bikinan admin selama billing_basis='period_based') -- satu
     * baris per cage per bulan kalender, qty flat (1) atau × net_kg
     * tergantung qty_basis pricing type-nya.
     *
     * Beda dari mekanisme lama (loop N periode per cage): sekarang cukup
     * SATU pengecekan "apakah cage ini aktif di bulan $asOf" per cage,
     * bukan enumerasi periode 1..N -- karena setiap panggilan
     * generateForCustomer() cuma menagih SATU bulan kalender (bulan yang
     * memuat $asOf), bukan mengejar semua bulan tertunggak sekaligus.
     * Admin yang mau menagih bulan lampau yang terlewat tinggal isi
     * `as_of` dengan tanggal di bulan itu (form Generate sudah mendukung
     * tanggal bebas).
     *
     * Semua cage milik customer diikutkan TANPA filter status: cage yang
     * sudah OUT tetap ditagih penuh untuk bulan dia masih aktif (tidak ada
     * refund) -- lihat BillingPeriodCalculator::isBillableInMonth().
     *
     * @param  Collection<int, Collection<int, RateCard>>  $rateCardsByPricingType  dikelompokkan per pricing_type_id, SEMUA period_based.
     */
    protected function planCalendarMonthLines(Customer $customer, Collection $rateCardsByPricingType, Carbon $asOf): Collection
    {
        $lines = collect();
        $month = $asOf->copy()->startOfMonth();
        $range = $this->calc->monthRange($month);
        $cages = Cage::where('customer_id', $customer->id)->with('product')->get();

        foreach ($rateCardsByPricingType as $rateCards) {
            $pricingType = $rateCards->first()->pricingType;
            $perKg = $pricingType->qty_basis === 'net_kg';

            foreach ($cages as $cage) {
                $rateCard = $this->findRateCard($rateCards, $cage);

                if (! $rateCard) {
                    continue;
                }

                $tglKeluar = $cage->tgl_keluar ? Carbon::parse($cage->tgl_keluar) : null;

                if (! $this->calc->isBillableInMonth($cage->tgl_masuk, $month, $tglKeluar)) {
                    continue;
                }

                $alreadyBilled = BillingPeriod::where('cage_id', $cage->id)
                    ->whereDate('tgl_mulai', $range['start'])
                    ->exists();

                if ($alreadyBilled) {
                    continue;
                }

                $qty = $perKg ? (float) $cage->net_kg : 1;
                $jumlah = max(round($qty * (float) $rateCard->tarif, 2), (float) $rateCard->minimum);

                $lines->push([
                    'deskripsi' => "Sewa {$cage->cage_id} ({$cage->product->kode}) — {$pricingType->nama} ({$range['start']->format('d/m/Y')}–{$range['end']->format('d/m/Y')})",
                    'qty' => $qty,
                    'satuan' => $perKg ? 'kg' : 'bulan',
                    'tarif' => $rateCard->tarif,
                    'jumlah' => $jumlah,
                    'billing_period' => [
                        'cage_id' => $cage->id,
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

    /**
     * Review 2 O8 (2026-09-07, keputusan user: "ya, tagih otomatis"):
     * biaya handling (rate_cards.biaya_handling, prd.md §17 pertanyaan
     * #3) -- satu baris per EVENT fisik, bukan per cage/periode:
     *   - Handling Masuk: sekali per stock_movement tipe IN (ditulis
     *     Penimbangan saat cage dibuat).
     *   - Handling Keluar: sekali per stock_movement tipe OUT -- partial
     *     pick berkali-kali = berkali-kali biaya handling keluar,
     *     konsisten dengan cara planPerKgHariLines() menghitung "satu
     *     event pick = satu baris tagihan sendiri", BUKAN diagregasi
     *     per cage.
     * Idempoten lewat kolom `handling_invoice_line_id` -- TERPISAH dari
     * `invoice_line_id` yang sudah dipakai per_kg_hari untuk menandai
     * baris SEWA pada movement OUT yang sama (satu FK tidak bisa nunjuk
     * ke dua baris tagihan berbeda pada baris yang sama).
     */
    protected function planHandlingLines(Customer $customer, Collection $rateCards, Carbon $asOf): Collection
    {
        $lines = collect();

        foreach (['IN', 'OUT'] as $tipe) {
            $movements = StockMovement::query()
                ->where('tipe', $tipe)
                ->whereNull('handling_invoice_line_id')
                ->whereDate('tanggal', '<=', $asOf)
                ->whereHas('cage', fn ($q) => $q->where('customer_id', $customer->id))
                ->with('cage.product')
                ->get();

            foreach ($movements as $movement) {
                $cage = $movement->cage;
                $rateCard = $this->findRateCard($rateCards, $cage);

                if (! $rateCard || (float) $rateCard->biaya_handling <= 0) {
                    continue;
                }

                $label = $tipe === 'IN' ? 'Handling Masuk' : 'Handling Keluar';

                $lines->push([
                    'deskripsi' => "{$label} {$cage->cage_id} ({$cage->product->kode})",
                    'qty' => 1,
                    'satuan' => 'kali',
                    'tarif' => $rateCard->biaya_handling,
                    'jumlah' => (float) $rateCard->biaya_handling,
                    'handling_movement_id' => $movement->id,
                ]);
            }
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
                // Review 3 P2 (2026-09-08): default jatuh tempo = periode_akhir
                // -- zero grace period yang diasumsikan (tidak ada konsep
                // "termin pelanggan" di skema Customer saat ini, jadi tidak
                // mengarang angka baku). Admin bisa override manual per-invoice
                // lewat form Ubah kalau kesepakatan pembayaran beda. Lihat
                // komentar lengkap di migration add_jatuh_tempo_to_invoices_table
                // & Invoice::umurPiutangHari().
                'jatuh_tempo' => $asOf,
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
                        // Review 2 Y11 (2026-09-07): tanpa ini, satu invoice
                        // dengan >1 baris sewa (mis. 2 cage sekaligus) tidak
                        // bisa ditelusuri baris MANA milik cage MANA.
                        'invoice_line_id' => $line->id,
                        'status' => 'ditagih',
                    ]);
                }

                if (isset($lineData['stock_movement_id'])) {
                    StockMovement::where('id', $lineData['stock_movement_id'])->update(['invoice_line_id' => $line->id]);
                }

                if (isset($lineData['handling_movement_id'])) {
                    StockMovement::where('id', $lineData['handling_movement_id'])->update(['handling_invoice_line_id' => $line->id]);
                }
            }

            $invoice->recalculateTotals();

            ActivityLogger::record('invoicing.generate', 'invoices', $invoice->id);

            return $invoice->fresh();
        });
    }
}
