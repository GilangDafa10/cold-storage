<?php

namespace App\Services;

use App\Models\BillingPeriod;
use App\Models\Cage;
use App\Models\Customer;
use App\Models\InboundOrder;
use App\Models\Invoice;
use App\Models\OutboundOrder;
use App\Models\PricingType;
use App\Models\RateCard;
use App\Models\StockMovement;
use App\Services\Billing\LedgerKey;
use App\Services\Billing\NothingToBill;
use Illuminate\Database\UniqueConstraintViolationException;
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
        $this->skippedCount = 0;
        $this->warnings = [];
        $asOf = ($asOf ?? now())->copy()->startOfDay();
        $rateCardsByPricingType = $customer->rateCards()->with('pricingType')->get()->groupBy('pricing_type_id');

        $storageTypeIds = $rateCardsByPricingType
            ->filter(fn (Collection $rcs) => in_array($rcs->first()->pricingType->billing_basis, PricingType::STORAGE_BASES, true))
            ->keys();
        $this->singleStorageTypeId = $storageTypeIds->count() === 1 ? (int) $storageTypeIds->first() : null;
        $this->collectWarnings($customer, $rateCardsByPricingType);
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
                $this->pushIfCreated($invoices, $this->createInvoiceFromPlan($customer, 'Sewa Bulanan', $plan, $asOf));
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

            $this->pushIfCreated($invoices, $this->createInvoiceFromPlan($customer, $pricingType->nama, $plan, $asOf));
        }

        // Revisi lanjutan #15 (2026-09-23): biaya transaksi otomatis Plug
        // In/Overtime -- independen dari pricing type/billing_basis
        // manapun (murni soal Inbound/Outbound Order yang menandai
        // checkbox-nya), jadi invoice SENDIRI, bukan digabung ke
        // "Sewa Bulanan" atau invoice per_event_per_day manapun.
        $transactionPlan = $this->planPlugInOvertimeLines($customer, $asOf);

        if ($transactionPlan->isNotEmpty()) {
            $this->pushIfCreated($invoices, $this->createInvoiceFromPlan($customer, 'Biaya Transaksi', $transactionPlan, $asOf));
        }

        return $invoices;
    }

    /**
     * Billing C2 (spek 9.6): kolom terstruktur baris invoice yang berasal
     * dari sebuah cage. Ditulis apa adanya ke invoice_lines (snapshot saat
     * generate: lokasi/code/kg tidak ikut berubah kalau cage berubah lagi).
     *
     * @param  array<string, mixed>  $extra
     * @return array<string, mixed>
     */
    protected function cageStruct(Cage $cage, PricingType $pricingType, array $extra): array
    {
        $cage->loadMissing(['product', 'location', 'cageAsset']);

        return array_merge([
            'pallet_no' => $cage->cage_id,
            'tipe' => $cage->product->kode,
            'lokasi' => $cage->location?->kode,
            'uom' => $cage->product->uom,
            'code' => $cage->nomor_code,
            'pricing_type_id' => $pricingType->id,
            'basis' => $pricingType->billing_basis,
            'cage_id' => $cage->id,
        ], $extra);
    }

    /** Jumlah baris yang dilewati karena sumbernya sudah ditagih (ledger_key bentrok) pada generate terakhir. */
    public int $skippedCount = 0;

    /**
     * Billing C5: peringatan pada generate terakhir -- cage yang TIDAK bisa
     * ditagih (tanpa pricing type, atau pricing type-nya belum punya tarif
     * untuk customer ini). Tidak menghentikan generate; ditampilkan ke user.
     *
     * @var array<int, string>
     */
    public array $warnings = [];

    /** id tipe storage bila customer punya TEPAT SATU (cadangan KB4 untuk cage tanpa pricing_type_id), selain itu null. */
    protected ?int $singleStorageTypeId = null;

    /** @param  Collection<int, Invoice>  $invoices */
    protected function pushIfCreated(Collection $invoices, ?Invoice $invoice): void
    {
        if ($invoice) {
            $invoices->push($invoice);
        }
    }

    /**
     * Cari rate card yang berlaku untuk cage tertentu: override per-produk
     * menang atas yang berlaku semua produk (product_id null) — prd.md §5.1.
     */
    protected function findRateCard(Collection $rateCards, Cage $cage): ?RateCard
    {
        // Billing C5 (R8): satu cage hanya ditagih di pricing type-nya SENDIRI
        // -- rate card tipe lain diabaikan (menutup bug D3: dobel-tagih bila
        // customer punya lebih dari satu tipe).
        $typeId = $this->effectivePricingTypeId($cage);

        if ($typeId === null) {
            return null;
        }

        $rateCards = $rateCards->filter(fn (RateCard $rc) => (int) $rc->pricing_type_id === $typeId);

        return $rateCards->first(fn (RateCard $rc) => $rc->product_id === $cage->product_id)
            ?? $rateCards->first(fn (RateCard $rc) => $rc->product_id === null);
    }

    /**
     * Pricing type efektif sebuah cage: yang tersimpan; bila kosong, aturan
     * KB4 (tepat satu tipe storage pada customer) sebagai cadangan runtime;
     * selain itu null = tidak ditagih.
     */
    protected function effectivePricingTypeId(Cage $cage): ?int
    {
        return $cage->pricing_type_id !== null ? (int) $cage->pricing_type_id : $this->singleStorageTypeId;
    }

    /**
     * @param  Collection<int, Collection<int, RateCard>>  $rateCardsByPricingType
     */
    protected function collectWarnings(Customer $customer, Collection $rateCardsByPricingType): void
    {
        $cages = Cage::where('customer_id', $customer->id)
            ->where(function ($q) {
                $q->where('status', '!=', 'OUT')
                    ->orWhereIn('id', StockMovement::whereNull('invoice_line_id')->select('cage_id'));
            })
            ->with('cageAsset', 'product')
            ->get();

        foreach ($cages as $cage) {
            $typeId = $this->effectivePricingTypeId($cage);

            if ($typeId === null) {
                $this->warnings[] = "Cage {$cage->cage_id} ({$customer->kode}) belum punya pricing type — tidak ditagih. Pilih di Daftar Cage / atur default customer.";

                continue;
            }

            if (! $this->findRateCard($rateCardsByPricingType->get($typeId, collect()), $cage)) {
                $nama = PricingType::find($typeId)?->nama ?? "#{$typeId}";
                $this->warnings[] = "Cage {$cage->cage_id} ({$customer->kode}): belum ada tarif untuk {$nama} — tidak ditagih.";
            }
        }
    }

    /**
     * Rencana baris untuk SEMUA pricing type period_based sekaligus (dulu
     * per_palet_periode & per_kg_periode, sekarang bisa pricing type
     * apapun bikinan admin selama billing_basis='period_based').
     *
     * Revisi P0 Item 3 Gap 2 (2026-09-22, spec v1.8 §9.4, disetujui user):
     * "bulan penuh" dihitung ROLLING dari `tgl_masuk` cage (bukan align
     * kalender lagi) lewat BillingPeriodCalculator::billableMonthsAndDays()
     * -- per cage per pricing type bisa menghasilkan SAMPAI 2 baris: "N
     * bulan penuh" (kalau months>0) dan/atau "sisa M hari" (kalau
     * remainderDays>0, tarif harian = tarif bulanan ÷ 30 tetap, TANPA floor
     * minimum_hari -- itu aturan Gap 1 khusus pricing type per_event_per_day,
     * bukan berlaku di sini). Cursor per cage (`cages.tgl_tertagih_sampai`)
     * di-update di createInvoiceFromPlan() supaya generate berikutnya tahu
     * mulai dari mana, TIDAK PERNAH menagih hari yang sama dua kali atau
     * melewatkan hari -- lihat komentar lengkap invarian ini di
     * billableMonthsAndDays().
     *
     * $asOf tetap menentukan BULAN KALENDER yang sedang "ditutup" (cadence
     * generate-nya, Item 3) -- effectiveEnd per cage = akhir bulan kalender
     * itu, dibatasi tgl_keluar cage kalau sudah keluar (tidak ada refund,
     * tetap ditagih penuh sampai tanggal keluar).
     *
     * @param  Collection<int, Collection<int, RateCard>>  $rateCardsByPricingType  dikelompokkan per pricing_type_id, SEMUA period_based.
     */
    protected function planCalendarMonthLines(Customer $customer, Collection $rateCardsByPricingType, Carbon $asOf): Collection
    {
        $lines = collect();
        $monthRange = $this->calc->monthRange($asOf->copy()->startOfMonth());
        $cages = Cage::where('customer_id', $customer->id)->with('product')->get();

        foreach ($rateCardsByPricingType as $rateCards) {
            $pricingType = $rateCards->first()->pricingType;
            $perKg = $pricingType->qty_basis === 'net_kg';

            foreach ($cages as $cage) {
                $rateCard = $this->findRateCard($rateCards, $cage);

                if (! $rateCard) {
                    continue;
                }

                $effectiveEnd = $cage->tgl_keluar
                    ? Carbon::parse($cage->tgl_keluar)->min($monthRange['end'])
                    : $monthRange['end'];

                $billedUntil = $cage->tgl_tertagih_sampai
                    ? Carbon::parse($cage->tgl_tertagih_sampai)
                    : $cage->tgl_masuk->copy()->subDay();

                if ($effectiveEnd->lessThanOrEqualTo($billedUntil)) {
                    continue; // cage belum masuk bulan ini, atau sudah keluar sebelum efektif periode ini.
                }

                $result = $this->calc->billableMonthsAndDays($cage->tgl_masuk, $billedUntil, $effectiveEnd);

                if ($result['months'] === 0 && $result['remainderDays'] === 0) {
                    continue;
                }

                $qtyBase = $perKg ? (float) $cage->net_kg : 1;
                $cageCursorUpdate = ['cage_id' => $cage->id, 'tgl_tertagih_sampai' => $result['newCursor']];

                if ($result['months'] > 0) {
                    $jumlah = max(round($qtyBase * (float) $rateCard->tarif * $result['months'], 2), (float) $rateCard->minimum);

                    $lines->push([
                        'deskripsi' => "Sewa {$cage->cage_id} ({$cage->product->kode}) — {$pricingType->nama} — {$result['months']} bulan penuh ({$result['monthsStart']->format('d/m/Y')}–{$result['monthsEnd']->format('d/m/Y')})",
                        'qty' => $qtyBase * $result['months'],
                        'satuan' => $perKg ? 'kg' : 'bulan',
                        'tarif' => $rateCard->tarif,
                        'jumlah' => $jumlah,
                        'billing_period' => [
                            'cage_id' => $cage->id,
                            'tgl_mulai' => $result['monthsStart'],
                            'tgl_selesai' => $result['monthsEnd'],
                            'tarif' => $rateCard->tarif,
                        ],
                        'cage_cursor_update' => $cageCursorUpdate,
                        'struct' => $this->cageStruct($cage, $pricingType, [
                            'ledger_key' => LedgerKey::periode($cage->id, 'sewa_bulan_penuh', $result['monthsStart']),
                            'jenis_baris' => 'sewa_bulan_penuh',
                            'tanggal' => $result['monthsEnd'],
                            'kg' => $perKg ? (float) $cage->net_kg : null,
                            'periode_awal' => $result['monthsStart'],
                            'periode_akhir' => $result['monthsEnd'],
                        ]),
                    ]);
                }

                if ($result['remainderDays'] > 0) {
                    $tarifHarian = (float) $rateCard->tarif / 30;
                    // Sengaja TANPA floor rate_card->minimum di sini --
                    // sisa hari basis Month bukan "event tagih" tersendiri
                    // seperti per_event_per_day, cuma ekor dari siklus
                    // bulanan yang sama; minimum sudah diterapkan di baris
                    // bulan penuh di atas (kalau ada).
                    $jumlahRemainder = round($qtyBase * $tarifHarian * $result['remainderDays'], 2);

                    $lines->push([
                        'deskripsi' => "Sewa {$cage->cage_id} ({$cage->product->kode}) — {$pricingType->nama} — sisa {$result['remainderDays']} hari ({$result['remainderStart']->format('d/m/Y')}–{$result['remainderEnd']->format('d/m/Y')})",
                        'qty' => $qtyBase * $result['remainderDays'],
                        'satuan' => $perKg ? 'kg' : 'hari',
                        'tarif' => $tarifHarian,
                        'jumlah' => $jumlahRemainder,
                        'billing_period' => [
                            'cage_id' => $cage->id,
                            'tgl_mulai' => $result['remainderStart'],
                            'tgl_selesai' => $result['remainderEnd'],
                            'tarif' => $tarifHarian,
                        ],
                        'cage_cursor_update' => $cageCursorUpdate,
                        'struct' => $this->cageStruct($cage, $pricingType, [
                            'ledger_key' => LedgerKey::periode($cage->id, 'sewa_sisa_hari', $result['remainderStart']),
                            'jenis_baris' => 'sewa_sisa_hari',
                            'tanggal' => $result['remainderEnd'],
                            'kg' => $perKg ? (float) $cage->net_kg : null,
                            'hari' => $result['remainderDays'],
                            'periode_awal' => $result['remainderStart'],
                            'periode_akhir' => $result['remainderEnd'],
                        ]),
                    ]);
                }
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

            // Revisi P0 Item 3 Gap 1 (2026-09-22, spec v1.8 §9.3a): hari
            // aktual di-floor ke minimum_hari pricing type (default 10 kalau
            // NULL) SEBELUM dikali kg×tarif -- bukan floor di angka Rupiah
            // akhir (beda dari rate_cards.minimum yang tetap berlaku
            // terpisah sebagai floor nominal). Contoh: keluar setelah 3 hari
            // tetap dihitung sebagai 10 hari (checklist §18 v1.8).
            $hariAktual = $this->calc->daysStored($cage->tgl_masuk, Carbon::parse($movement->tanggal));
            $hari = max($hariAktual, $rateCard->pricingType->minimum_hari ?? 10);
            $jumlah = max(round((float) $movement->net_kg * $hari * (float) $rateCard->tarif, 2), (float) $rateCard->minimum);

            $lines->push([
                'deskripsi' => "Keluar {$cage->cage_id} ({$cage->product->kode}) — {$movement->net_kg} kg × {$hari} hari (tgl keluar {$movement->tanggal->format('d/m/Y')})",
                'qty' => (float) $movement->net_kg,
                'satuan' => 'kg',
                'tarif' => $rateCard->tarif,
                'jumlah' => $jumlah,
                'stock_movement_id' => $movement->id,
                'struct' => $this->cageStruct($cage, $rateCard->pricingType, [
                    'ledger_key' => LedgerKey::movement($movement->id, 'sewa_harian'),
                    'jenis_baris' => 'sewa_harian',
                    'tanggal' => $movement->tanggal,
                    'referensi' => $movement->referenceLabel(),
                    'kg' => (float) $movement->net_kg,
                    'hari' => $hari,
                    'stock_movement_id' => $movement->id,
                ]),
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
                    'struct' => $this->cageStruct($cage, $rateCard->pricingType, [
                        'ledger_key' => LedgerKey::movement($movement->id, $tipe === 'IN' ? 'handling_masuk' : 'handling_keluar'),
                        'jenis_baris' => $tipe === 'IN' ? 'handling_masuk' : 'handling_keluar',
                        'tanggal' => $movement->tanggal,
                        'referensi' => $movement->referenceLabel(),
                        'kg' => (float) $movement->net_kg,
                        'stock_movement_id' => $movement->id,
                    ]),
                ]);
            }
        }

        return $lines;
    }

    /**
     * Revisi lanjutan #15 (2026-09-23, disetujui user): biaya transaksi
     * otomatis Plug In & Overtime -- flat qty=1 per Inbound/Outbound
     * Order yang menandai checkbox-nya (BUKAN per movement seperti
     * Handling Masuk/Keluar di atas). Tarif dari `customers.biaya_plugin`/
     * `biaya_overtime` (flat per customer, tidak tergantung produk/
     * pricing type). Idempoten lewat `*_invoice_line_id` per order
     * (di-update di createInvoiceFromPlan() lewat 'order_marker').
     */
    protected function planPlugInOvertimeLines(Customer $customer, Carbon $asOf): Collection
    {
        $lines = collect();

        $specs = [
            ['model' => InboundOrder::class, 'type' => 'inbound', 'label' => 'Inbound', 'flag' => 'pakai_plugin', 'marker' => 'plugin_invoice_line_id', 'tarifField' => 'biaya_plugin', 'jenis' => 'Plug In'],
            ['model' => InboundOrder::class, 'type' => 'inbound', 'label' => 'Inbound', 'flag' => 'pakai_overtime', 'marker' => 'overtime_invoice_line_id', 'tarifField' => 'biaya_overtime', 'jenis' => 'Overtime'],
            ['model' => OutboundOrder::class, 'type' => 'outbound', 'label' => 'Outbound', 'flag' => 'pakai_plugin', 'marker' => 'plugin_invoice_line_id', 'tarifField' => 'biaya_plugin', 'jenis' => 'Plug In'],
            ['model' => OutboundOrder::class, 'type' => 'outbound', 'label' => 'Outbound', 'flag' => 'pakai_overtime', 'marker' => 'overtime_invoice_line_id', 'tarifField' => 'biaya_overtime', 'jenis' => 'Overtime'],
        ];

        foreach ($specs as $spec) {
            $orders = $spec['model']::query()
                ->where('customer_id', $customer->id)
                ->where($spec['flag'], true)
                ->whereNull($spec['marker'])
                ->whereDate('tanggal', '<=', $asOf)
                ->get();

            foreach ($orders as $order) {
                $tarif = (float) $customer->{$spec['tarifField']};

                $lines->push([
                    'deskripsi' => "{$spec['jenis']} — {$spec['label']} {$order->no}",
                    'qty' => 1,
                    'satuan' => 'kali',
                    'tarif' => $tarif,
                    'jumlah' => $tarif,
                    'order_marker' => [
                        'model' => $spec['model'],
                        'id' => $order->id,
                        'column' => $spec['marker'],
                    ],
                    'struct' => [
                        'ledger_key' => LedgerKey::order($spec['type'], $order->id, $spec['jenis'] === 'Plug In' ? 'plugin' : 'overtime'),
                        'jenis_baris' => $spec['jenis'] === 'Plug In' ? 'plugin' : 'overtime',
                        'tanggal' => $order->tanggal,
                        'referensi' => $order->no,
                        'uom' => 'kali',
                    ],
                ]);
            }
        }

        return $lines;
    }

    protected function createInvoiceFromPlan(Customer $customer, string $metode, Collection $plan, Carbon $asOf): ?Invoice
    {
        try {
            return $this->createInvoiceFromPlanOrFail($customer, $metode, $plan, $asOf);
        } catch (NothingToBill) {
            return null; // semua baris ternyata sudah ditagih -> tidak ada invoice kosong
        }
    }

    protected function createInvoiceFromPlanOrFail(Customer $customer, string $metode, Collection $plan, Carbon $asOf): Invoice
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
                // PPN otomatis: snapshot tarif & faktor DPP Pengaturan SAAT INI.
                ...(new Invoice)->snapshotPpnFromSetting(),
            ]);

            foreach ($plan as $lineData) {
                // Billing C4: penjaga anti-dobel di DATABASE (ledger_key UNIQUE).
                // Insert dibungkus transaksi bersarang (savepoint) supaya
                // pelanggaran unique -- mis. proses generate lain yang menagih
                // sumber yang sama pada saat bersamaan -- hanya membatalkan
                // baris ini ("sudah ditagih"), bukan seluruh invoice / 500.
                // Efek samping baris (billing_period, penanda movement, kursor)
                // ikut dilewati: sudah diterapkan oleh penagih pertamanya.
                try {
                    $line = DB::transaction(fn () => $invoice->lines()->create([
                        'deskripsi' => $lineData['deskripsi'],
                        'qty' => $lineData['qty'],
                        'satuan' => $lineData['satuan'],
                        'tarif' => $lineData['tarif'],
                        'jumlah' => $lineData['jumlah'],
                        ...($lineData['struct'] ?? []),
                    ]));
                } catch (UniqueConstraintViolationException) {
                    $this->skippedCount++;

                    continue;
                }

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

                if (isset($lineData['order_marker'])) {
                    $marker = $lineData['order_marker'];
                    $marker['model']::where('id', $marker['id'])->update([$marker['column'] => $line->id]);
                }

                // Revisi P0 Item 3 Gap 2 (2026-09-22): majukan cursor
                // "sudah ditagih sampai tanggal berapa" per cage -- WAJIB
                // di dalam transaksi yang sama dengan pembuatan baris
                // invoice/billing_period, supaya kalau ada apa pun yang
                // gagal di tengah, cursor TIDAK ikut maju tanpa baris
                // tagihannya benar-benar tersimpan (idempoten lintas retry).
                if (isset($lineData['cage_cursor_update'])) {
                    Cage::where('id', $lineData['cage_cursor_update']['cage_id'])
                        ->update(['tgl_tertagih_sampai' => $lineData['cage_cursor_update']['tgl_tertagih_sampai']]);
                }
            }

            if (! $invoice->lines()->exists()) {
                throw new NothingToBill;
            }

            $invoice->recalculateTotals();

            ActivityLogger::record('invoicing.generate', 'invoices', $invoice->id);

            return $invoice->fresh();
        });
    }
}
