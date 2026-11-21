<?php

namespace App\Services;

use App\Models\BillingPeriod;
use App\Models\Cage;
use App\Models\Customer;
use App\Models\InboundOrder;
use App\Models\Invoice;
use App\Models\InvoiceLine;
use App\Models\OutboundOrder;
use App\Models\PricingType;
use App\Models\RateCard;
use App\Models\Setting;
use App\Models\StockMovement;
use App\Models\SundryCharge;
use App\Services\Billing\BillingBlocked;
use App\Services\Billing\BillingCalculator;
use App\Services\Billing\BillingInputFactory;
use App\Services\Billing\BillingLine;
use App\Services\Billing\BillingRate;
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
    /** Fresh read snapshot, discarded before every generation/preview operation. */
    protected array $billingData = [];

    protected bool $batchPreview = false;

    protected ?Setting $previewSetting = null;

    /** Preview multiple customers with shared eager-loading, never a cross-request cache. */
    public function previewForCustomers(Collection $customers, Carbon $asOf): Collection
    {
        if ($customers->isEmpty()) {
            return collect();
        }

        $this->loadBillingData($customers->pluck('id')->all());
        $this->previewSetting = Setting::current();
        $this->batchPreview = true;

        try {
            return $customers->mapWithKeys(fn (Customer $customer) => [
                $customer->id => $this->previewForCustomer($customer, $asOf),
            ]);
        } finally {
            $this->batchPreview = false;
            $this->billingData = [];
            $this->previewSetting = null;
        }
    }

    protected function loadBillingData(array $customerIds): void
    {
        $this->billingData = [
            'rates' => RateCard::whereIn('customer_id', $customerIds)->with('pricingType')->get()->groupBy('customer_id'),
            'cages' => Cage::whereIn('customer_id', $customerIds)->with([
                'product', 'cageAsset', 'location',
                'stockMovements' => fn ($query) => $query->orderBy('id'),
                'stockMovements.invoiceLine', 'stockMovements.pickReference.outboundOrder',
            ])->get()->groupBy('customer_id'),
            'inbound' => InboundOrder::whereIn('customer_id', $customerIds)->with([
                'cages.product', 'cages.cageAsset', 'cages.location',
                'cages.stockMovements' => fn ($query) => $query->orderBy('id'),
            ])->get()->groupBy('customer_id'),
            'outbound' => OutboundOrder::whereIn('customer_id', $customerIds)->with([
                'picks' => fn ($query) => $query->whereNotNull('picked_at'),
                'picks.cage.product', 'picks.cage.cageAsset', 'picks.cage.location',
                'picks.cage.stockMovements',
            ])->get()->groupBy('customer_id'),
            'sundries' => SundryCharge::whereIn('customer_id', $customerIds)->whereNull('cancelled_at')->get()->groupBy('customer_id'),
            'invoices' => Invoice::whereIn('customer_id', $customerIds)->get()->groupBy('customer_id'),
            'handling_history' => InvoiceLine::with('invoice')
                ->whereHas('invoice', fn ($query) => $query->whereIn('customer_id', $customerIds))
                ->where(fn ($query) => $query->where('jenis_baris', 'handling')
                    ->orWhereIn('id', StockMovement::whereNotNull('handling_invoice_line_id')->select('handling_invoice_line_id')))
                ->get()->groupBy(fn (InvoiceLine $line) => $line->invoice->customer_id),
        ];
    }

    protected function customerData(string $key, Customer $customer): Collection
    {
        return $this->billingData[$key]->get($customer->id, collect());
    }

    /** @var Collection<int, RateCard> */
    protected Collection $rateCards;

    public function __construct(
        protected BillingPeriodCalculator $calc,
        protected BillingCalculator $calculator,
        protected BillingInputFactory $inputs,
    ) {
        $this->rateCards = collect();
    }

    /**
     * Billing C8: generate invoice BULANAN untuk SATU customer -- satu invoice
     * per (customer, bulan tagihan). `$asOf` = tanggal mana pun DALAM bulan
     * tagihan (default: bulan lalu). Aturan:
     *  - KB8: bulan yang belum berakhir tidak boleh di-generate (pakai pratinjau);
     *  - R9 : bulan ditagih BERURUTAN -- bulan sebelumnya yang masih punya
     *         tagihan tetapi belum punya invoice harus di-generate lebih dulu;
     *  - R10/KB7: invoice Terbit/Lunas tidak pernah diubah; item baru yang
     *         ketahuan belakangan otomatis ikut bulan berikutnya;
     *  - invoice Draft bulan itu: baris baru ditambahkan (idempoten, ledger_key).
     *
     *
     * @param  bool  $strict  false = lewati KB8 & R9 (hanya uji/impor; tidak pernah dipakai layar).
     * @return Collection<int, Invoice> invoice yang dibuat/diperbarui (kosong bila tidak ada yang perlu ditagih).
     *
     * @throws BillingBlocked bulan belum berakhir / ada bulan sebelumnya yang belum di-generate.
     */
    public function generateForCustomer(Customer $customer, ?Carbon $asOf = null, bool $strict = true): Collection
    {
        return app(StockReservationService::class)->run($customer->id, function () use ($customer, $asOf, $strict) {
            $month = Invoice::billingMonthFor($asOf ?? now()->subMonthNoOverflow());

            $this->prepare($customer);

            // `$strict = false` HANYA untuk uji/impor data: melewati KB8 & R9. Layar selalu ketat.
            app(PendingGateOutService::class)->assertBillable($customer, $month);
            if ($strict) {
                $this->guardMonth($customer, $month, preview: false);
            }

            $plan = $this->planMonth($customer, $month);
            $this->warnings = array_values(array_unique($this->warnings));

            if ($plan->isEmpty()) {
                return collect();
            }

            $invoice = $this->createOrAppendMonthlyInvoice($customer, $plan, $month);

            return $invoice ? collect([$invoice]) : collect();
        });
    }

    /**
     * Billing C8 (KB8): PRATINJAU tagihan sebuah bulan -- tanpa menyimpan apa
     * pun, boleh untuk bulan yang belum berakhir. Mengembalikan baris & total
     * perkiraan (PPN memakai Pengaturan saat ini) + peringatan + alasan bila
     * generate sungguhan akan ditolak.
     *
     * @return array{lines: array<int, array<string, mixed>>, subtotal: float, dpp: float, ppn: float, total: float, warnings: array<int, string>, blocked: ?string, month: Carbon}
     */
    public function previewForCustomer(Customer $customer, Carbon $asOf): array
    {
        $month = Invoice::billingMonthFor($asOf);
        $this->prepare($customer);

        $blocked = null;
        $blockedByGateOut = false;
        try {
            app(PendingGateOutService::class)->assertBillable($customer, $month);
            $this->guardMonth($customer, $month, preview: true);
        } catch (BillingBlocked $e) {
            $blocked = $e->getMessage();
            $blockedByGateOut = in_array($e->getCode(), [PendingGateOutService::BILLING_BLOCKED, PendingGateOutService::REVIEW_BLOCKED], true);
        }

        // bulan yang belum berakhir: generate sungguhan akan ditolak, tapi pratinjaunya tetap ditampilkan
        if ($blocked === null && now()->startOfDay()->lessThanOrEqualTo(Invoice::tanggalTerbitFor($month))) {
            $blocked = 'Bulan '.$month->translatedFormat('F Y').' belum berakhir — generate sungguhan baru bisa setelah bulan berakhir.';
        }

        $plan = $blockedByGateOut || ($blocked && str_contains($blocked, 'di-generate lebih dulu')) ? collect() : $this->planMonth($customer, $month);
        if ($blockedByGateOut) {
            $this->warnings[] = $blocked;
        }
        $this->warnings = array_values(array_unique($this->warnings));

        $subtotal = round((float) $plan->sum('jumlah'), 2);
        $setting = $this->previewSetting ?? Setting::current();
        $dpp = round($subtotal * $setting->dpp_numerator / max(1, $setting->dpp_denominator));
        $ppn = round($dpp * (float) $setting->ppn_rate / 100);

        return [
            'lines' => $plan->map(fn (array $l) => [
                'deskripsi' => $l['deskripsi'], 'qty' => $l['qty'], 'satuan' => $l['satuan'], 'tarif' => (float) $l['tarif'], 'jumlah' => (float) $l['jumlah'],
                'jenis' => $l['struct']['jenis_baris'] ?? null,
                'cage_id' => $l['struct']['cage_id'] ?? null,
                'kg' => $l['struct']['kg'] ?? null,
                'hari' => $l['struct']['hari'] ?? null,
                'periode_awal' => $l['struct']['periode_awal'] ?? null,
                'periode_akhir' => $l['struct']['periode_akhir'] ?? null,
            ])->values()->all(),
            'subtotal' => $subtotal,
            'dpp' => $dpp,
            'ppn' => $ppn,
            'total' => round($subtotal + $ppn),
            'warnings' => $this->warnings,
            'blocked' => $blocked,
            'month' => $month,
        ];
    }

    /** Siapkan status per-customer (peringatan, tipe storage tunggal, rate card). */
    protected function prepare(Customer $customer): void
    {
        if (! $this->batchPreview) {
            $this->loadBillingData([$customer->id]);
        }

        $this->skippedCount = 0;
        $this->warnings = [];
        $this->appendedToExisting = false;
        $this->rateCards = $this->customerData('rates', $customer);

        $byType = $this->rateCards->groupBy('pricing_type_id');
        $storageTypeIds = $byType
            ->filter(fn (Collection $rcs) => in_array($rcs->first()->pricingType->billing_basis, PricingType::STORAGE_BASES, true))
            ->keys();
        $this->singleStorageTypeId = $storageTypeIds->count() === 1 ? (int) $storageTypeIds->first() : null;
        $this->collectWarnings($customer, $byType);
    }

    /**
     * KB8 + R9. Pratinjau melewati KB8 (bulan berjalan boleh dipratinjau) tetapi
     * tetap memeriksa R9.
     */
    protected function guardMonth(Customer $customer, Carbon $month, bool $preview): void
    {
        if (! $preview && now()->startOfDay()->lessThanOrEqualTo(Invoice::tanggalTerbitFor($month))) {
            throw new BillingBlocked('Bulan '.$month->translatedFormat('F Y').' belum berakhir. Generate baru bisa setelah bulan berakhir — gunakan Pratinjau untuk perkiraan.');
        }

        $blokir = $this->firstBlockingMonth($customer, $month);

        if ($blokir) {
            throw new BillingBlocked('Bulan '.$blokir->translatedFormat('F Y').' masih punya tagihan yang belum di-generate — di-generate lebih dulu (bulan ditagih berurutan).');
        }
    }

    /** R9: bulan paling awal sebelum $month yang belum punya invoice tetapi masih punya tagihan (pending). */
    protected function firstBlockingMonth(Customer $customer, Carbon $month): ?Carbon
    {
        $awal = $this->earliestMonth($customer);

        if (! $awal) {
            return null;
        }

        $simpan = $this->warnings; // perencanaan bulan-bulan lalu tidak boleh menggandakan peringatan
        $m = $awal->copy();

        while ($m->lessThan($month)) {
            $adaInvoice = $this->customerData('invoices', $customer)
                ->contains(fn (Invoice $invoice) => $invoice->billing_month?->isSameDay($m) ?? false);

            if (! $adaInvoice && $this->planMonth($customer, $m)->isNotEmpty()) {
                $this->warnings = $simpan;

                return $m;
            }

            $m->addMonthNoOverflow();
        }

        $this->warnings = $simpan;

        return null;
    }

    /** Bulan paling awal yang punya sesuatu untuk ditagih (cage masuk / order) -- batas bawah iterasi bulan. */
    protected function earliestMonth(Customer $customer): ?Carbon
    {
        $tanggal = collect([
            $this->customerData('cages', $customer)->min('tgl_masuk'),
            $this->customerData('inbound', $customer)->min('tanggal'),
            $this->customerData('outbound', $customer)->min('tanggal'),
            $this->customerData('sundries', $customer)->min('occurred_on'),
        ])->filter()->map(fn ($t) => Carbon::parse($t))->min();

        return $tanggal ? Invoice::billingMonthFor($tanggal) : null;
    }

    /**
     * Billing C8: invoice bulanan (customer, billing_month) -- buat baru; bila
     * sudah ada dan masih Draft, baris baru DITAMBAHKAN (idempoten lewat
     * ledger_key); bila sudah Terbit/Lunas TIDAK diubah (R10): tagihan baru
     * otomatis ikut bulan berikutnya (KB7), jadi di sini hanya diberi peringatan.
     */
    protected function createOrAppendMonthlyInvoice(Customer $customer, Collection $plan, Carbon $month): ?Invoice
    {
        $this->appendedToExisting = false;

        $existing = Invoice::where('customer_id', $customer->id)
            ->where('billing_month', '>=', $month->toDateString())
            ->where('billing_month', '<', $month->copy()->addDay()->toDateString())
            ->first();

        if ($existing && ! $existing->isDraft()) {
            $this->warnings[] = "Invoice {$existing->no} untuk {$month->translatedFormat('F Y')} sudah ".ucfirst($existing->status).' dan tidak diubah — tagihan baru bulan ini otomatis masuk invoice bulan berikutnya.';

            return null;
        }

        if ($existing) {
            $this->appendedToExisting = true;
        }

        return $this->createInvoiceFromPlan($customer, 'Tagihan Bulanan', $plan, Invoice::tanggalTerbitFor($month), $existing);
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

    /** Billing C7: true bila generate terakhir menambah baris ke invoice Draft bulan itu (bukan invoice baru). */
    public bool $appendedToExisting = false;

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
        $cages = $this->customerData('cages', $customer)->filter(
            fn (Cage $cage) => $cage->status->value !== 'OUT'
                || $cage->stockMovements->contains(fn (StockMovement $movement) => $movement->invoice_line_id === null)
        );

        foreach ($cages as $cage) {
            $typeId = $this->effectivePricingTypeId($cage);

            if ($typeId === null) {
                $this->warnings[] = "Cage {$cage->cage_id} ({$customer->kode}) belum punya pricing type — tidak ditagih. Pilih di Detail Cage / atur default customer.";

                continue;
            }

            if (! $this->findRateCard($rateCardsByPricingType->get($typeId, collect()), $cage)) {
                $nama = PricingType::find($typeId)?->nama ?? "#{$typeId}";
                $this->warnings[] = "Cage {$cage->cage_id} ({$customer->kode}): belum ada tarif untuk {$nama} — tidak ditagih.";
            }
        }
    }

    /**
     * Billing C8: rencana baris PENDING untuk bulan tagihan $month -- semua
     * baris yang belum tercatat di ledger, dari:
     *  - basis harian : setiap bulan dari masuknya cage s.d. $month (R4), lewat
     *                   BillingCalculator;
     *  - basis bulanan: BillingCalculator dengan kursor (R6) s.d. akhir $month;
     *  - biaya transaksi: kejadian bertanggal <= akhir $month yang belum ditagih.
     * Item bulan-bulan lalu yang baru ketahuan otomatis ikut (KB7).
     *
     * @return Collection<int, array<string, mixed>>
     */
    protected function planMonth(Customer $customer, Carbon $month): Collection
    {
        $lines = collect();
        $storageCards = $this->rateCards->filter(fn (RateCard $rc) => in_array($rc->pricingType->billing_basis, PricingType::STORAGE_BASES, true));
        $cages = $this->customerData('cages', $customer);

        foreach ($cages as $cage) {
            $rateCard = $this->findRateCard($storageCards, $cage);

            if (! $rateCard) {
                continue;
            }

            $type = $rateCard->pricingType;
            $rate = $this->inputs->rateFrom($rateCard);
            $input = $this->inputs->fromCage($cage);

            if ($rate->basis === BillingRate::BASIS_DAY && collect($input->exits)->contains(fn ($exit) => $exit->alreadyBilled)) {
                $this->warnings[] = "Cage {$cage->cage_id}: ada berat keluar yang sudah ditagih rumus lama. Preview hanya memuat tagihan yang belum tercatat; berat tersebut tidak ditagih ulang.";
            }

            $bulanBulan = $rate->basis === BillingRate::BASIS_DAY
                ? $this->monthsBetween(Invoice::billingMonthFor($cage->tgl_masuk), $month)
                : [$month];

            foreach ($bulanBulan as $m) {
                foreach ($this->calculator->calculate($input, $rate, $m) as $bl) {
                    $lines->push($this->toPlanLine($bl, $cage, $rateCard, $type));
                }
            }
        }

        $lines = $lines->concat($this->planTransactionLines(
            $customer,
            $this->rateCards->filter(fn (RateCard $rc) => $rc->pricingType->billing_basis === PricingType::BASIS_TRANSACTION),
            Invoice::tanggalTerbitFor($month)
        ));

        foreach ($this->customerData('sundries', $customer) as $charge) {
            if ($charge->invoice_line_id || $charge->occurred_on->greaterThan(Invoice::tanggalTerbitFor($month))) {
                continue;
            }
            $order = $charge->inbound_id
                ? $this->customerData('inbound', $customer)->firstWhere('id', $charge->inbound_id)
                : $this->customerData('outbound', $customer)->firstWhere('id', $charge->outbound_id);
            $lines->push([
                'deskripsi' => 'Sundries: '.$charge->description.' — '.$order?->no,
                'qty' => $charge->quantity, 'satuan' => $charge->unit,
                'tarif' => $charge->rate, 'jumlah' => $charge->amount,
                'sundry_charge_id' => $charge->id,
                'struct' => ['ledger_key' => 'sundries:'.$charge->id, 'jenis_baris' => 'sundries',
                    'pricing_type_id' => $charge->pricing_type_id, 'basis' => 'transaction',
                    'tanggal' => $charge->occurred_on, 'referensi' => $order?->no],
            ]);
        }

        // hanya yang BELUM ada di ledger (baris yang sudah ditagih di invoice mana pun dilewati)
        $keys = $lines->pluck('struct.ledger_key')->filter()->all();
        $sudah = $keys === [] ? [] : InvoiceLine::whereIn('ledger_key', $keys)->pluck('ledger_key')->flip();

        return $lines->reject(fn (array $l) => isset($l['struct']['ledger_key']) && isset($sudah[$l['struct']['ledger_key']]))->values();
    }

    /** @return array<int, Carbon> awal tiap bulan dari $from s.d. $to (inklusif). */
    protected function monthsBetween(Carbon $from, Carbon $to): array
    {
        $out = [];
        for ($m = $from->copy(); $m->lessThanOrEqualTo($to); $m->addMonthNoOverflow()) {
            $out[] = $m->copy();
        }

        return $out;
    }

    /** Ubah BillingLine (kalkulator murni) menjadi baris rencana yang dipahami createInvoiceFromPlan(). */
    protected function toPlanLine(BillingLine $bl, Cage $cage, RateCard $rateCard, PricingType $type): array
    {
        $key = match ($bl->jenisBaris) {
            BillingLine::SEWA_HARIAN => LedgerKey::movement((int) $bl->movementId, 'sewa_harian'),
            default => LedgerKey::periode($cage->id, $bl->jenisBaris, $bl->periodeAwal),
        };

        $line = [
            'deskripsi' => $bl->deskripsi,
            'qty' => $bl->qty,
            'satuan' => $bl->satuan,
            'tarif' => $bl->tarif,
            'jumlah' => $bl->jumlah,
            'struct' => $this->cageStruct($cage, $type, [
                'ledger_key' => $key,
                'jenis_baris' => $bl->jenisBaris,
                'tanggal' => $bl->tanggal,
                'referensi' => $bl->referensi,
                'kg' => $bl->kg,
                'hari' => $bl->hari,
                'periode_awal' => $bl->periodeAwal,
                'periode_akhir' => $bl->periodeAkhir,
                'stock_movement_id' => $bl->movementId,
            ]),
        ];

        if ($bl->jenisBaris === BillingLine::SEWA_HARIAN) {
            $line['stock_movement_id'] = $bl->movementId; // penanda: movement ini sudah ditagih sewanya
        }

        if ($bl->newCursor !== null) { // basis bulanan: catat periode & majukan kursor
            $line['billing_period'] = ['cage_id' => $cage->id, 'tgl_mulai' => $bl->periodeAwal, 'tgl_selesai' => $bl->periodeAkhir, 'tarif' => $bl->tarif];
            $line['cage_cursor_update'] = ['cage_id' => $cage->id, 'tgl_tertagih_sampai' => $bl->newCursor];
        }

        return $line;
    }

    /**
     * Billing C6 (basis Transaction, R7): biaya per KEJADIAN, qty x tarif --
     * menggantikan planHandlingLines() (biaya_handling) dan
     * planPlugInOvertimeLines() (centang + customers.biaya_*). Tarif berasal
     * dari rate_cards bertipe Transaction (pricing_types.billing_basis =
     * 'transaction', pemicu inbound/outbound/plug_in/overtime); tarif 0 pada
     * rate card yang ADA tetap menghasilkan baris; tanpa rate card = tidak
     * ditagih (Plug In/Overtime dengan jam > 0 tanpa tarif diberi peringatan).
     *
     *   Inbound   : satu baris per CAGE pada Inbound Order (qty 1 palet).
     *   Outbound  : satu baris per CAGE BERBEDA pada Outbound Order (KB5,
     *               qty 1 palet), dari pick yang sudah discan -- partial pick
     *               berkali-kali pada cage yang sama dalam satu order = 1 baris.
     *   Plug In / Overtime : satu baris per order, qty = jam (desimal).
     *
     * Anti-dobel: penanda lama (`handling_invoice_line_id` pada movement,
     * `plugin_/overtime_invoice_line_id` pada order) tetap dihormati dan diisi,
     * jadi tagihan handling/plug-in yang SUDAH terbit dengan mekanisme lama tidak
     * ditagih ulang; ditambah ledger_key (C4).
     *
     * @param  Collection<int, RateCard>  $transactionCards  rate card bertipe Transaction milik customer
     */
    protected function planTransactionLines(Customer $customer, Collection $transactionCards, Carbon $asOf): Collection
    {
        $lines = $this->planHandlingLines($customer, $transactionCards->filter(fn ($card) => $card->pricingType->trigger === 'handling'), $asOf);

        // (tanpa keluar dini bila tidak ada rate card transaksi: order dengan jam > 0
        // tetap harus menghasilkan peringatan "belum punya tarif" di bawah.)
        $byTrigger = $transactionCards->groupBy(fn (RateCard $rc) => $rc->pricingType->trigger);

        // --- Inbound: per cage pada Inbound Order ---
        foreach ($byTrigger->get('inbound', collect()) as $rateCard) {
            $type = $rateCard->pricingType;

            $orders = $this->customerData('inbound', $customer)
                ->filter(fn (InboundOrder $order) => $order->tanggal->lessThan($asOf->copy()->addDay()->startOfDay()));

            foreach ($orders as $order) {
                foreach ($order->cages as $cage) {
                    // tarif produk-spesifik menang atas yang berlaku semua produk
                    $card = $this->findTransactionCard($transactionCards, $type->id, $cage->product_id);

                    if (! $card || $card->id !== $rateCard->id) {
                        continue;
                    }

                    $in = $cage->stockMovements->sortBy('id')->firstWhere('tipe', 'IN');

                    if ($in && $in->handling_invoice_line_id) {
                        continue; // sudah ditagih (mekanisme handling lama)
                    }

                    $lines->push([
                        'deskripsi' => "Inbound {$cage->cage_id} ({$cage->product->kode}) — {$order->no}",
                        'qty' => 1,
                        'satuan' => 'palet',
                        'tarif' => $rateCard->tarif,
                        'jumlah' => round((float) $rateCard->tarif, 2),
                        'movement_marker_ids' => $in ? [$in->id] : [],
                        'struct' => $this->cageStruct($cage, $type, [
                            'ledger_key' => LedgerKey::inboundCage($cage->id, $type->id),
                            'jenis_baris' => 'inbound',
                            'tanggal' => $order->tanggal,
                            'referensi' => $order->no,
                            'kg' => $in ? (float) $in->net_kg : (float) $cage->net_kg,
                            'uom' => 'Pallet',
                        ]),
                    ]);
                }
            }
        }

        // --- Outbound: per cage berbeda pada Outbound Order (KB5) ---
        foreach ($byTrigger->get('outbound', collect()) as $rateCard) {
            $type = $rateCard->pricingType;

            $orders = $this->customerData('outbound', $customer)
                ->filter(fn (OutboundOrder $order) => $order->tanggal->lessThan($asOf->copy()->addDay()->startOfDay()));

            foreach ($orders as $order) {
                foreach ($order->picks->groupBy('cage_id') as $cageId => $picks) {
                    $cage = $picks->first()->cage;

                    if (! $cage) {
                        continue;
                    }

                    $card = $this->findTransactionCard($transactionCards, $type->id, $cage->product_id);

                    if (! $card || $card->id !== $rateCard->id) {
                        continue;
                    }

                    $movements = $cage->stockMovements->where('tipe', 'OUT')
                        ->where('ref_type', 'pick')->whereIn('ref_id', $picks->pluck('id'));

                    if ($movements->contains(fn ($m) => $m->handling_invoice_line_id)) {
                        continue; // sudah ditagih (mekanisme handling lama)
                    }

                    $lines->push([
                        'deskripsi' => "Outbound {$cage->cage_id} ({$cage->product->kode}) — {$order->no}",
                        'qty' => 1,
                        'satuan' => 'palet',
                        'tarif' => $rateCard->tarif,
                        'jumlah' => round((float) $rateCard->tarif, 2),
                        'movement_marker_ids' => $movements->pluck('id')->all(),
                        'struct' => $this->cageStruct($cage, $type, [
                            'ledger_key' => LedgerKey::outboundCage($order->id, $cage->id, $type->id),
                            'jenis_baris' => 'outbound',
                            'tanggal' => $order->tanggal,
                            'referensi' => $order->no,
                            'kg' => (float) $movements->sum('net_kg'),
                            'uom' => 'Pallet',
                        ]),
                    ]);
                }
            }
        }

        // --- Plug In / Overtime: per order, qty = jam ---
        $jamSpecs = [
            ['trigger' => 'plug_in', 'jenis' => 'plugin', 'label' => 'Plug In', 'jamKolom' => 'plugin_jam', 'marker' => 'plugin_invoice_line_id'],
            ['trigger' => 'overtime', 'jenis' => 'overtime', 'label' => 'Overtime', 'jamKolom' => 'overtime_jam', 'marker' => 'overtime_invoice_line_id'],
        ];

        foreach ($jamSpecs as $spec) {
            $cards = $byTrigger->get($spec['trigger'], collect())->filter(fn (RateCard $rc) => $rc->product_id === null);

            foreach ([[InboundOrder::class, 'inbound', 'Inbound'], [OutboundOrder::class, 'outbound', 'Outbound']] as [$model, $tipe, $tipeLabel]) {
                $orders = $this->customerData($tipe, $customer)
                    ->filter(fn ($order) => $order->{$spec['jamKolom']} > 0
                        && $order->{$spec['marker']} === null
                        && $order->tanggal->lessThan($asOf->copy()->addDay()->startOfDay()));

                if ($orders->isNotEmpty() && $cards->isEmpty()) {
                    foreach ($orders as $order) {
                        $this->warnings[] = "{$spec['label']} pada {$order->no} ({$customer->kode}) belum punya tarif — tidak ditagih. Buat tarif tipe {$spec['label']} di Master Tarif.";
                    }

                    continue;
                }

                foreach ($cards as $rateCard) {
                    $type = $rateCard->pricingType;

                    foreach ($orders as $order) {
                        $jam = (float) $order->{$spec['jamKolom']};

                        $lines->push([
                            'deskripsi' => "{$spec['label']} — {$tipeLabel} {$order->no} (".rtrim(rtrim(number_format($jam, 2, ',', '.'), '0'), ',').' jam)',
                            'qty' => $jam,
                            'satuan' => 'jam',
                            'tarif' => $rateCard->tarif,
                            'jumlah' => round($jam * (float) $rateCard->tarif, 2),
                            'order_marker' => ['model' => $model, 'id' => $order->id, 'column' => $spec['marker']],
                            'struct' => [
                                'ledger_key' => LedgerKey::jamOrder($tipe, $order->id, $spec['jenis'], $type->id),
                                'jenis_baris' => $spec['jenis'],
                                'tanggal' => $order->tanggal,
                                'referensi' => $order->no,
                                'uom' => 'Hour',
                                'pricing_type_id' => $type->id,
                                'basis' => $type->billing_basis,
                            ],
                        ]);
                    }
                }
            }
        }

        return $lines;
    }

    /** BM is charged either on initial receipt kg OR on each actual exit kg, never both. */
    protected function planHandlingLines(Customer $customer, Collection $cards, Carbon $asOf): Collection
    {
        $lines = collect();
        $orders = $this->customerData('inbound', $customer)->keyBy('id');
        $history = $this->customerData('handling_history', $customer);

        foreach ($this->customerData('cages', $customer) as $cage) {
            $order = $orders->get($cage->inbound_id);
            if (! $order || $order->tanggal->greaterThan($asOf) || Carbon::parse($cage->tgl_masuk)->startOfDay()->greaterThan($asOf)) {
                continue;
            }
            $input = $this->inputs->fromCage($cage);
            $events = $order->handling_billing_timing === 'on_exit'
                ? collect($input->exits)->filter(fn ($exit) => $exit->tanggal->lessThanOrEqualTo($asOf))->map(fn ($exit) => [
                    'key' => 'bm|out|movement:'.$exit->movementId, 'kg' => $exit->kg,
                    'date' => $exit->tanggal, 'reference' => $exit->referensi, 'movement_id' => $exit->movementId,
                ])
                : collect([['key' => 'bm|in|cage:'.$cage->id, 'kg' => $input->initialKg,
                    'date' => $input->tglMasuk, 'reference' => $order->no, 'movement_id' => null]]);
            $events = $events->filter(fn ($event) => $event['kg'] > 0);
            if ($events->isEmpty()) {
                continue;
            }

            // Old positive handling charges are not silently charged a second time.
            // Zero-value pallet lines do not count as BM and must not suppress it.
            $markerIds = $cage->stockMovements->pluck('handling_invoice_line_id')->filter();
            if ($history->contains(fn ($line) => $markerIds->contains($line->id) && (float) $line->jumlah > 0 && $line->jenis_baris !== 'handling')) {
                $this->warnings[] = "BM {$cage->cage_id} dilewati: sudah ada tagihan handling lama. Periksa riwayat sebelum penyesuaian.";

                continue;
            }
            $previous = $history->where('cage_id', $cage->id)->where('jenis_baris', 'handling');
            if ($previous->contains(fn ($line) => $order->handling_billing_timing === 'on_exit'
                ? $line->ledger_key === 'bm|in|cage:'.$cage->id
                : str_starts_with((string) $line->ledger_key, 'bm|out|'))) {
                $this->warnings[] = "BM {$cage->cage_id} dilewati: perjanjian berbeda dari riwayat tagihan.";

                continue;
            }
            $billedKeys = $previous->pluck('ledger_key')->flip();
            $events = $events->reject(fn ($event) => isset($billedKeys[$event['key']]));
            if ($events->isEmpty()) {
                continue;
            }
            $eligible = $cards->filter(fn ($card) => $card->product_id === null || $card->product_id === $cage->product_id);
            $specific = $eligible->where('product_id', $cage->product_id);
            $eligible = $specific->isNotEmpty() ? $specific : $eligible;
            if ($eligible->count() !== 1) {
                $this->warnings[] = "BM-KG {$customer->kode} / {$cage->product->kode}: ".($eligible->isEmpty()
                    ? 'belum punya tarif; isi Master Tarif.' : 'ada lebih dari satu tarif bongkar muat; pilih satu agar tidak ditagih ganda.');

                continue;
            }
            $card = $eligible->first();
            foreach ($events as $event) {
                $lines->push([
                    'deskripsi' => "Bongkar muat {$cage->cage_id} — {$event['reference']}",
                    'qty' => $event['kg'], 'satuan' => 'kg', 'tarif' => $card->tarif,
                    'jumlah' => round($event['kg'] * (float) $card->tarif, 2),
                    'struct' => $this->cageStruct($cage, $card->pricingType, [
                        'ledger_key' => $event['key'], 'jenis_baris' => 'handling',
                        'tanggal' => $event['date'], 'referensi' => $event['reference'],
                        'stock_movement_id' => $event['movement_id'], 'kg' => $event['kg'], 'uom' => 'KG',
                    ]),
                ]);
            }
        }

        return $lines;
    }

    /** Rate card Transaction untuk (tipe, produk): override produk menang atas yang berlaku semua produk. */
    protected function findTransactionCard(Collection $transactionCards, int $pricingTypeId, ?int $productId): ?RateCard
    {
        $cards = $transactionCards->filter(fn (RateCard $rc) => (int) $rc->pricing_type_id === $pricingTypeId);

        return $cards->first(fn (RateCard $rc) => $productId !== null && $rc->product_id === $productId)
            ?? $cards->first(fn (RateCard $rc) => $rc->product_id === null);
    }

    protected function createInvoiceFromPlan(Customer $customer, string $metode, Collection $plan, Carbon $asOf, ?Invoice $existing = null): ?Invoice
    {
        try {
            return $this->createInvoiceFromPlanOrFail($customer, $metode, $plan, $asOf, $existing);
        } catch (NothingToBill) {
            return null; // semua baris ternyata sudah ditagih -> tidak ada invoice kosong
        }
    }

    protected function createInvoiceFromPlanOrFail(Customer $customer, string $metode, Collection $plan, Carbon $asOf, ?Invoice $existing = null): Invoice
    {
        return DB::transaction(function () use ($customer, $metode, $plan, $asOf, $existing) {
            $periodeAwal = $plan->min(fn ($l) => $l['billing_period']['tgl_mulai'] ?? Invoice::billingMonthFor($asOf));

            if ($existing) {
                // Billing C7: tambah baris ke invoice Draft bulan ini -- header
                // (bulan, referensi, tanggal terbit) tidak diubah; rentang periode diperlebar.
                $invoice = $existing;
                $invoice->update([
                    'periode_awal' => min($existing->periode_awal, $periodeAwal),
                    'periode_akhir' => max($existing->periode_akhir, $asOf),
                ]);
            } else {
                $month = Invoice::billingMonthFor($asOf);
                $tanggalTerbit = Invoice::tanggalTerbitFor($month);
                $setting = Setting::current();
                $terms = $customer->payment_terms_days ?? $setting->default_payment_terms_days ?? 0;

                $invoice = Invoice::create([
                    'customer_id' => $customer->id,
                    'periode_awal' => $periodeAwal,
                    'periode_akhir' => $asOf,
                    // Billing C7: header bulanan -- bulan tagihan, referensi {kode}-{YYYYMM},
                    // Tanggal terbit akhir bulan; termin dan referensi pajak dibekukan saat dibuat.
                    'billing_month' => $month,
                    'billing_reference' => Invoice::billingReferenceFor($customer, $month),
                    'tanggal' => $tanggalTerbit,
                    'jatuh_tempo' => $tanggalTerbit->copy()->addDays($terms),
                    'billing_email' => $customer->billing_email,
                    'payment_terms_days' => $terms,
                    'withholds_pph23' => (bool) $customer->withholds_pph23,
                    'pph23_rate' => $setting->pph23_rate ?? 2,
                    'coretax_code' => $setting->coretax_code ?? '04',
                    'metode' => $metode,
                    'status' => 'draft',
                    // PPN otomatis: snapshot tarif & faktor DPP Pengaturan SAAT INI.
                    ...(new Invoice)->snapshotPpnFromSetting(),
                ]);
            }

            $ditambahkan = 0;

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

                $ditambahkan++;
                if (isset($lineData['sundry_charge_id'])) {
                    SundryCharge::whereKey($lineData['sundry_charge_id'])->update(['invoice_line_id' => $line->id]);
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

                if (! empty($lineData['movement_marker_ids'])) {
                    StockMovement::whereIn('id', $lineData['movement_marker_ids'])->update(['handling_invoice_line_id' => $line->id]);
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

            if ($ditambahkan === 0) {
                throw new NothingToBill; // semua baris sudah ditagih: invoice kosong dibatalkan / invoice Draft tidak berubah
            }

            $invoice->recalculateTotals();

            ActivityLogger::record('invoicing.generate', 'invoices', $invoice->id);

            return $invoice->fresh();
        });
    }
}
