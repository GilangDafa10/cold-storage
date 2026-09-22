<?php

namespace Tests\Feature;

use App\CageStatus;
use App\Models\BillingPeriod;
use App\Models\Cage;
use App\Models\Customer;
use App\Models\InboundOrder;
use App\Models\Invoice;
use App\Models\PalletType;
use App\Models\PricingType;
use App\Models\Product;
use App\Models\RateCard;
use App\Models\StockMovement;
use App\Services\InvoiceGenerationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class InvoiceGenerationServiceTest extends TestCase
{
    use RefreshDatabase;

    protected Customer $customer;

    protected Product $product;

    protected function setUp(): void
    {
        parent::setUp();

        $this->customer = Customer::create(['kode' => 'CUST1', 'nama' => 'PT Uji']);
        $this->product = Product::create(['customer_id' => $this->customer->id, 'kode' => 'SKU1', 'deskripsi' => 'Produk Uji', 'uom' => 'dus', 'berat_per_dus' => 20]);
    }

    protected function pricingTypeId(string $nama): int
    {
        return PricingType::where('nama', $nama)->value('id');
    }

    protected function makeCage(array $overrides = []): Cage
    {
        static $seq = 0;
        $seq++;

        $palletType = PalletType::create(['nama' => "Palet {$seq}", 'tare_kg' => 20]);
        $inbound = InboundOrder::create(['customer_id' => $this->customer->id, 'tanggal' => now()]);

        return Cage::create(array_merge([
            'cage_id' => "CG-TEST-{$seq}",
            'barcode' => "CG-TEST-{$seq}",
            'inbound_id' => $inbound->id,
            'product_id' => $this->product->id,
            'customer_id' => $this->customer->id,
            'jumlah_dus_awal' => 20,
            'jumlah_dus_sisa' => 20,
            'pallet_type_id' => $palletType->id,
            'gross_kg' => 420,
            'tare_kg' => 20,
            'net_kg' => 400,
            'lot_no' => 'LOT1',
            'status' => CageStatus::STORED->value,
            'tgl_masuk' => Carbon::parse('2026-05-05'),
        ], $overrides));
    }

    public function test_per_palet_periode_bills_one_period_using_prd_example_dates(): void
    {
        $cage = $this->makeCage();
        RateCard::create([
            'customer_id' => $this->customer->id,
            'product_id' => null,
            'pricing_type_id' => $this->pricingTypeId('Per Palet / Periode 30 Hari'),
            'tarif' => 150000,
            'minimum' => 0,
            'biaya_handling' => 0,
        ]);

        // 3 Juni = hari ke-29 dari 5 Mei -- masih periode 1.
        $invoices = app(InvoiceGenerationService::class)->generateForCustomer($this->customer, Carbon::parse('2026-06-03'));

        $this->assertCount(1, $invoices);
        $invoice = $invoices->first();
        $this->assertSame('Per Palet / Periode 30 Hari', $invoice->metode);
        $this->assertSame(1, $invoice->lines()->count());
        $this->assertEquals(150000, $invoice->subtotal);
        $this->assertEquals(150000, $invoice->total);

        $billingPeriod = BillingPeriod::where('cage_id', $cage->id)->where('periode_ke', 1)->firstOrFail();
        $this->assertTrue($billingPeriod->tgl_mulai->isSameDay(Carbon::parse('2026-05-05')));
        $this->assertTrue($billingPeriod->tgl_selesai->isSameDay(Carbon::parse('2026-06-03')));
    }

    /**
     * Review 3 P2 (2026-09-08): invoice baru harus dapat jatuh_tempo
     * otomatis (default = periode_akhir, zero grace period yang
     * diasumsikan -- lihat komentar lengkap di
     * InvoiceGenerationService::createInvoiceFromPlan()), bukan NULL --
     * admin bisa ubah manual belakangan lewat form Ubah kalau kesepakatan
     * pembayaran dengan customer itu beda.
     */
    public function test_generated_invoice_gets_jatuh_tempo_defaulting_to_periode_akhir(): void
    {
        $this->makeCage();
        RateCard::create([
            'customer_id' => $this->customer->id, 'product_id' => null,
            'pricing_type_id' => $this->pricingTypeId('Per Palet / Periode 30 Hari'), 'tarif' => 150000, 'minimum' => 0, 'biaya_handling' => 0,
        ]);

        $invoices = app(InvoiceGenerationService::class)->generateForCustomer($this->customer, Carbon::parse('2026-06-03'));

        $invoice = $invoices->first();
        $this->assertNotNull($invoice->jatuh_tempo);
        $this->assertTrue($invoice->jatuh_tempo->isSameDay($invoice->periode_akhir));
    }

    public function test_per_palet_periode_bills_second_period_once_day_30_reached_and_first_period_not_rebilled(): void
    {
        $cage = $this->makeCage();
        RateCard::create([
            'customer_id' => $this->customer->id,
            'product_id' => null,
            'pricing_type_id' => $this->pricingTypeId('Per Palet / Periode 30 Hari'),
            'tarif' => 150000,
            'minimum' => 0,
            'biaya_handling' => 0,
        ]);

        $service = app(InvoiceGenerationService::class);

        // Generate pertama di akhir periode 1.
        $service->generateForCustomer($this->customer, Carbon::parse('2026-06-03'));

        // Generate lagi di hari ke-30 (4 Juni) -- prd.md §5.6: "tertagih
        // lagi otomatis pada 4 Juni". Harus munculkan periode 2 SAJA,
        // periode 1 tidak boleh ditagih ulang.
        $invoices = $service->generateForCustomer($this->customer, Carbon::parse('2026-06-04'));

        $this->assertCount(1, $invoices);
        $this->assertSame(1, $invoices->first()->lines()->count());
        $this->assertDatabaseHas('billing_periods', ['cage_id' => $cage->id, 'periode_ke' => 2]);
        $this->assertSame(2, BillingPeriod::where('cage_id', $cage->id)->count());
    }

    public function test_regenerating_same_day_does_not_duplicate_billing(): void
    {
        $this->makeCage();
        RateCard::create([
            'customer_id' => $this->customer->id,
            'product_id' => null,
            'pricing_type_id' => $this->pricingTypeId('Per Palet / Periode 30 Hari'),
            'tarif' => 150000,
            'minimum' => 0,
            'biaya_handling' => 0,
        ]);

        $service = app(InvoiceGenerationService::class);
        $service->generateForCustomer($this->customer, Carbon::parse('2026-06-03'));
        $invoicesSecondRun = $service->generateForCustomer($this->customer, Carbon::parse('2026-06-03'));

        $this->assertCount(0, $invoicesSecondRun, 'tidak ada yang perlu ditagih lagi -- periode 1 sudah tertagih');
        $this->assertSame(1, Invoice::count());
    }

    public function test_cage_already_out_still_continues_being_billed_no_refund(): void
    {
        // prd.md §5.6: cage keluar di tengah periode tetap ditagih penuh,
        // tidak ada refund -- status cage tidak relevan untuk billing.
        $this->makeCage(['status' => CageStatus::OUT->value, 'jumlah_dus_sisa' => 0, 'net_kg' => 0, 'location_id' => null]);
        RateCard::create([
            'customer_id' => $this->customer->id,
            'product_id' => null,
            'pricing_type_id' => $this->pricingTypeId('Per Palet / Periode 30 Hari'),
            'tarif' => 150000,
            'minimum' => 0,
            'biaya_handling' => 0,
        ]);

        $invoices = app(InvoiceGenerationService::class)->generateForCustomer($this->customer, Carbon::parse('2026-06-03'));

        $this->assertCount(1, $invoices);
        $this->assertEquals(150000, $invoices->first()->subtotal);
    }

    public function test_cage_out_before_next_period_starts_is_not_billed_for_periods_after_it_left(): void
    {
        // Review 2 R4 (2026-09-07): cage keluar 20 Mei (masih di dalam
        // periode 1, 5 Mei-3 Juni) tapi invoice baru di-generate jauh
        // belakangan (7 September) -- dulu ini SALAH membuat periode 2, 3,
        // 4, dst sampai tanggal generate ($asOf), padahal barangnya sudah
        // tidak ada di gudang sejak 20 Mei. Sekarang cuma boleh periode 1
        // (periode yang sedang berjalan SAAT keluar, ditagih penuh sesuai
        // prd.md §9.1a -- tidak ada refund), TIDAK ada periode setelahnya.
        $cage = $this->makeCage([
            'status' => CageStatus::OUT->value,
            'jumlah_dus_sisa' => 0,
            'net_kg' => 0,
            'location_id' => null,
            'tgl_keluar' => Carbon::parse('2026-05-20'),
        ]);
        RateCard::create([
            'customer_id' => $this->customer->id,
            'product_id' => null,
            'pricing_type_id' => $this->pricingTypeId('Per Palet / Periode 30 Hari'),
            'tarif' => 150000,
            'minimum' => 0,
            'biaya_handling' => 0,
        ]);

        $invoices = app(InvoiceGenerationService::class)->generateForCustomer($this->customer, Carbon::parse('2026-09-07'));

        $this->assertCount(1, $invoices);
        $this->assertSame(1, $invoices->first()->lines()->count());
        $this->assertEquals(150000, $invoices->first()->subtotal, 'cuma 1 periode (yang sedang berjalan saat keluar), bukan berkali-kali sampai tanggal generate');
        $this->assertSame(1, BillingPeriod::where('cage_id', $cage->id)->count());
        $this->assertDatabaseMissing('billing_periods', ['cage_id' => $cage->id, 'periode_ke' => 2]);
    }

    public function test_per_kg_periode_bills_based_on_current_net_kg(): void
    {
        $this->makeCage(['net_kg' => 350]);
        RateCard::create([
            'customer_id' => $this->customer->id,
            'product_id' => null,
            'pricing_type_id' => $this->pricingTypeId('Per Kg / Periode 30 Hari'),
            'tarif' => 500,
            'minimum' => 0,
            'biaya_handling' => 0,
        ]);

        $invoices = app(InvoiceGenerationService::class)->generateForCustomer($this->customer, Carbon::parse('2026-06-03'));

        $this->assertEquals(350 * 500, $invoices->first()->subtotal);
    }

    public function test_minimum_charge_applies_when_computed_amount_is_lower(): void
    {
        $this->makeCage();
        RateCard::create([
            'customer_id' => $this->customer->id,
            'product_id' => null,
            'pricing_type_id' => $this->pricingTypeId('Per Palet / Periode 30 Hari'),
            'tarif' => 1000,
            'minimum' => 200000,
            'biaya_handling' => 0,
        ]);

        $invoices = app(InvoiceGenerationService::class)->generateForCustomer($this->customer, Carbon::parse('2026-06-03'));

        $this->assertEquals(200000, $invoices->first()->subtotal);
    }

    public function test_per_kg_hari_produces_one_line_per_pick_event_not_aggregated(): void
    {
        $cage = $this->makeCage();
        RateCard::create([
            'customer_id' => $this->customer->id,
            'product_id' => null,
            'pricing_type_id' => $this->pricingTypeId('Per Kg / Hari'),
            'tarif' => 100,
            'minimum' => 0,
            'biaya_handling' => 0,
        ]);

        // Satu cage keluar 3x (prd.md §13 acceptance item) -- masing-masing
        // net_kg & tanggal keluar beda, jadi jumlah hari beda pula.
        StockMovement::create(['cage_id' => $cage->id, 'tipe' => 'OUT', 'dus' => 5, 'net_kg' => 100, 'tanggal' => '2026-05-10']); // 5 hari
        StockMovement::create(['cage_id' => $cage->id, 'tipe' => 'OUT', 'dus' => 5, 'net_kg' => 100, 'tanggal' => '2026-05-20']); // 15 hari
        StockMovement::create(['cage_id' => $cage->id, 'tipe' => 'OUT', 'dus' => 10, 'net_kg' => 200, 'tanggal' => '2026-06-01']); // 27 hari

        $invoices = app(InvoiceGenerationService::class)->generateForCustomer($this->customer, Carbon::parse('2026-06-03'));

        $this->assertCount(1, $invoices);
        $invoice = $invoices->first();
        $this->assertSame(3, $invoice->lines()->count(), 'satu cage keluar 3x harus jadi 3 baris tagihan berbeda (prd.md §13)');

        $jumlahs = $invoice->lines()->pluck('jumlah')->sort()->values();
        $this->assertEquals([50000.0, 150000.0, 540000.0], $jumlahs->map(fn ($j) => (float) $j)->all());
    }

    public function test_per_kg_hari_does_not_rebill_already_invoiced_movement(): void
    {
        $cage = $this->makeCage();
        RateCard::create([
            'customer_id' => $this->customer->id,
            'product_id' => null,
            'pricing_type_id' => $this->pricingTypeId('Per Kg / Hari'),
            'tarif' => 100,
            'minimum' => 0,
            'biaya_handling' => 0,
        ]);

        StockMovement::create(['cage_id' => $cage->id, 'tipe' => 'OUT', 'dus' => 5, 'net_kg' => 100, 'tanggal' => '2026-05-10']);

        $service = app(InvoiceGenerationService::class);
        $service->generateForCustomer($this->customer, Carbon::parse('2026-06-03'));
        $second = $service->generateForCustomer($this->customer, Carbon::parse('2026-06-10'));

        $this->assertCount(0, $second);
    }

    /**
     * Review 2 O8 (2026-09-07, keputusan user: "ya, tagih otomatis"):
     * biaya handling MASUK -- sekali per stock_movement tipe IN.
     */
    public function test_handling_masuk_is_billed_once_per_inbound_movement(): void
    {
        $cage = $this->makeCage();
        RateCard::create([
            'customer_id' => $this->customer->id,
            'product_id' => null,
            'pricing_type_id' => $this->pricingTypeId('Per Palet / Periode 30 Hari'),
            'tarif' => 150000,
            'minimum' => 0,
            'biaya_handling' => 25000,
        ]);
        StockMovement::create(['cage_id' => $cage->id, 'tipe' => 'IN', 'dus' => 20, 'net_kg' => 400, 'tanggal' => '2026-05-05']);

        $invoices = app(InvoiceGenerationService::class)->generateForCustomer($this->customer, Carbon::parse('2026-06-03'));

        $this->assertCount(1, $invoices);
        $handlingLine = $invoices->first()->lines()->where('deskripsi', 'like', 'Handling Masuk%')->first();
        $this->assertNotNull($handlingLine, 'baris Handling Masuk harus ada di invoice');
        $this->assertEquals(25000, (float) $handlingLine->jumlah);

        $movement = StockMovement::where('cage_id', $cage->id)->where('tipe', 'IN')->firstOrFail();
        $this->assertSame($handlingLine->id, $movement->handling_invoice_line_id);
    }

    /**
     * Handling KELUAR -- per EVENT (partial pick 2x = 2 baris handling
     * keluar terpisah), bukan diagregasi per cage. Baris handling ini
     * juga HARUS terpisah dari baris SEWA per_kg_hari pada movement OUT
     * yang sama (dua kolom penanda beda: invoice_line_id vs
     * handling_invoice_line_id).
     */
    public function test_handling_keluar_is_billed_per_outbound_event_separately_from_per_kg_hari_rental_line(): void
    {
        $cage = $this->makeCage();
        RateCard::create([
            'customer_id' => $this->customer->id,
            'product_id' => null,
            'pricing_type_id' => $this->pricingTypeId('Per Kg / Hari'),
            'tarif' => 100,
            'minimum' => 0,
            'biaya_handling' => 30000,
        ]);
        StockMovement::create(['cage_id' => $cage->id, 'tipe' => 'OUT', 'dus' => 5, 'net_kg' => 100, 'tanggal' => '2026-05-10']);
        StockMovement::create(['cage_id' => $cage->id, 'tipe' => 'OUT', 'dus' => 5, 'net_kg' => 100, 'tanggal' => '2026-05-20']);

        $invoice = app(InvoiceGenerationService::class)->generateForCustomer($this->customer, Carbon::parse('2026-06-03'))->first();

        // 2 baris sewa (per_kg_hari, satu per event) + 2 baris handling keluar.
        $this->assertSame(4, $invoice->lines()->count());
        $handlingLines = $invoice->lines()->where('deskripsi', 'like', 'Handling Keluar%')->get();
        $this->assertCount(2, $handlingLines);
        $this->assertTrue($handlingLines->every(fn ($l) => (float) $l->jumlah === 30000.0));

        // Kedua movement OUT harus punya invoice_line_id (sewa) DAN
        // handling_invoice_line_id (handling) terisi, dan keduanya
        // menunjuk ke BARIS YANG BERBEDA (bukan sama).
        foreach (StockMovement::where('cage_id', $cage->id)->get() as $movement) {
            $this->assertNotNull($movement->invoice_line_id, 'baris sewa per_kg_hari harus tetap tertandai');
            $this->assertNotNull($movement->handling_invoice_line_id, 'baris handling harus tertandai terpisah');
            $this->assertNotSame($movement->invoice_line_id, $movement->handling_invoice_line_id);
        }
    }

    public function test_handling_not_billed_when_rate_card_biaya_handling_is_zero(): void
    {
        $cage = $this->makeCage();
        RateCard::create([
            'customer_id' => $this->customer->id,
            'product_id' => null,
            'pricing_type_id' => $this->pricingTypeId('Per Palet / Periode 30 Hari'),
            'tarif' => 150000,
            'minimum' => 0,
            'biaya_handling' => 0,
        ]);
        StockMovement::create(['cage_id' => $cage->id, 'tipe' => 'IN', 'dus' => 20, 'net_kg' => 400, 'tanggal' => '2026-05-05']);

        $invoice = app(InvoiceGenerationService::class)->generateForCustomer($this->customer, Carbon::parse('2026-06-03'))->first();

        $this->assertSame(1, $invoice->lines()->count(), 'cuma baris sewa, tidak ada baris handling kalau biaya_handling = 0');
        $this->assertSame(0, $invoice->lines()->where('deskripsi', 'like', 'Handling%')->count());
    }

    public function test_handling_does_not_rebill_already_invoiced_movement(): void
    {
        $cage = $this->makeCage();
        RateCard::create([
            'customer_id' => $this->customer->id,
            'product_id' => null,
            'pricing_type_id' => $this->pricingTypeId('Per Palet / Periode 30 Hari'),
            'tarif' => 150000,
            'minimum' => 0,
            'biaya_handling' => 25000,
        ]);
        StockMovement::create(['cage_id' => $cage->id, 'tipe' => 'IN', 'dus' => 20, 'net_kg' => 400, 'tanggal' => '2026-05-05']);

        $service = app(InvoiceGenerationService::class);
        $service->generateForCustomer($this->customer, Carbon::parse('2026-06-03'));
        // Hari ke-30 -- periode 2 mulai, jadi masih ada invoice baru
        // (baris sewa periode 2), TAPI baris handling masuk TIDAK boleh
        // muncul lagi (movement IN yang sama sudah ditagih handling-nya).
        $second = $service->generateForCustomer($this->customer, Carbon::parse('2026-06-04'));

        $this->assertCount(1, $second);
        $this->assertSame(0, $second->first()->lines()->where('deskripsi', 'like', 'Handling%')->count());
    }
}
