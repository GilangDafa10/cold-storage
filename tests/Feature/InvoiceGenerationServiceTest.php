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

/**
 * Revisi P0 Item 3 (2026-09-22, disetujui user): pricing type period_based
 * (dulu per_palet_periode & per_kg_periode) sekarang ditagih per BULAN
 * KALENDER dan DIGABUNG jadi satu invoice per customer per bulan --
 * ditulis ulang total dari versi lama yang menguji siklus 30-hari-dari-
 * tgl_masuk. per_event_per_day (dulu per_kg_hari) TIDAK berubah perilaku
 * sama sekali (tetap immediate/terpisah), test-nya dipertahankan apa
 * adanya.
 */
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

    public function test_period_based_bills_current_calendar_month(): void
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

        $invoices = app(InvoiceGenerationService::class)->generateForCustomer($this->customer, Carbon::parse('2026-06-15'));

        $this->assertCount(1, $invoices);
        $invoice = $invoices->first();
        $this->assertSame('Sewa Bulanan', $invoice->metode);
        $this->assertSame(1, $invoice->lines()->count());
        $this->assertEquals(150000, $invoice->subtotal);
        $this->assertEquals(150000, $invoice->total);

        $billingPeriod = BillingPeriod::where('cage_id', $cage->id)->firstOrFail();
        $this->assertTrue($billingPeriod->tgl_mulai->isSameDay(Carbon::parse('2026-06-01')));
        $this->assertTrue($billingPeriod->tgl_selesai->isSameDay(Carbon::parse('2026-06-30')));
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

        $invoices = app(InvoiceGenerationService::class)->generateForCustomer($this->customer, Carbon::parse('2026-06-15'));

        $invoice = $invoices->first();
        $this->assertNotNull($invoice->jatuh_tempo);
        $this->assertTrue($invoice->jatuh_tempo->isSameDay($invoice->periode_akhir));
    }

    public function test_generating_for_next_month_bills_again_current_month_not_rebilled(): void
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

        $service->generateForCustomer($this->customer, Carbon::parse('2026-06-15'));

        // Bulan berikutnya -- harus munculkan tagihan Juli SAJA, Juni
        // tidak boleh ditagih ulang.
        $invoices = $service->generateForCustomer($this->customer, Carbon::parse('2026-07-15'));

        $this->assertCount(1, $invoices);
        $this->assertSame(1, $invoices->first()->lines()->count());
        $this->assertDatabaseHas('billing_periods', ['cage_id' => $cage->id, 'tgl_mulai' => '2026-07-01 00:00:00']);
        $this->assertSame(2, BillingPeriod::where('cage_id', $cage->id)->count());
    }

    public function test_regenerating_same_month_does_not_duplicate_billing(): void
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
        $invoicesSecondRun = $service->generateForCustomer($this->customer, Carbon::parse('2026-06-28'));

        $this->assertCount(0, $invoicesSecondRun, 'tidak ada yang perlu ditagih lagi -- bulan Juni sudah tertagih');
        $this->assertSame(1, Invoice::count());
    }

    public function test_cage_already_out_this_month_still_billed_full_month_no_refund(): void
    {
        // Cage keluar di tengah bulan tetap ditagih 1 bulan penuh, tidak
        // ada refund -- status cage tidak relevan untuk billing.
        $this->makeCage([
            'status' => CageStatus::OUT->value, 'jumlah_dus_sisa' => 0, 'net_kg' => 0, 'location_id' => null,
            'tgl_keluar' => Carbon::parse('2026-06-10'),
        ]);
        RateCard::create([
            'customer_id' => $this->customer->id,
            'product_id' => null,
            'pricing_type_id' => $this->pricingTypeId('Per Palet / Periode 30 Hari'),
            'tarif' => 150000,
            'minimum' => 0,
            'biaya_handling' => 0,
        ]);

        $invoices = app(InvoiceGenerationService::class)->generateForCustomer($this->customer, Carbon::parse('2026-06-15'));

        $this->assertCount(1, $invoices);
        $this->assertEquals(150000, $invoices->first()->subtotal);
    }

    public function test_cage_that_left_a_previous_month_is_not_billed_for_later_months(): void
    {
        // Cage keluar Mei, tapi invoice baru di-generate jauh belakangan
        // (September) -- tidak boleh menagih Juni/Juli/Agustus/September,
        // barangnya sudah tidak ada di gudang sejak Mei.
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

        $this->assertCount(0, $invoices, 'cage sudah keluar sebelum September mulai -- tidak ada yang ditagih untuk bulan itu');
        $this->assertSame(0, BillingPeriod::where('cage_id', $cage->id)->count());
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

        $invoices = app(InvoiceGenerationService::class)->generateForCustomer($this->customer, Carbon::parse('2026-06-15'));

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

        $invoices = app(InvoiceGenerationService::class)->generateForCustomer($this->customer, Carbon::parse('2026-06-15'));

        $this->assertEquals(200000, $invoices->first()->subtotal);
    }

    /**
     * Perilaku BARU dari revisi P0 Item 3: customer yang punya DUA pricing
     * type period_based sekaligus (mis. satu produk per Palet, produk lain
     * per Kg -- masing-masing rate card beda product_id supaya tidak
     * ambigu) HARUS digabung jadi SATU invoice bulanan, bukan 2 invoice
     * terpisah seperti perilaku lama (1 invoice per pricing type).
     */
    public function test_two_period_based_pricing_types_consolidate_into_one_monthly_invoice(): void
    {
        $productB = Product::create(['customer_id' => $this->customer->id, 'kode' => 'SKU2', 'deskripsi' => 'Produk Uji 2', 'uom' => 'dus', 'berat_per_dus' => 20]);

        $this->makeCage(); // pakai $this->product (SKU1)
        $this->makeCage(['product_id' => $productB->id, 'net_kg' => 200]);

        RateCard::create([
            'customer_id' => $this->customer->id,
            'product_id' => $this->product->id,
            'pricing_type_id' => $this->pricingTypeId('Per Palet / Periode 30 Hari'),
            'tarif' => 150000,
            'minimum' => 0,
            'biaya_handling' => 0,
        ]);
        RateCard::create([
            'customer_id' => $this->customer->id,
            'product_id' => $productB->id,
            'pricing_type_id' => $this->pricingTypeId('Per Kg / Periode 30 Hari'),
            'tarif' => 500,
            'minimum' => 0,
            'biaya_handling' => 0,
        ]);

        $invoices = app(InvoiceGenerationService::class)->generateForCustomer($this->customer, Carbon::parse('2026-06-15'));

        $this->assertCount(1, $invoices, 'kedua pricing type period_based harus digabung jadi satu invoice, bukan dua');
        $invoice = $invoices->first();
        $this->assertSame(2, $invoice->lines()->count());
        $this->assertEquals(150000 + (200 * 500), $invoice->subtotal);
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

        $invoices = app(InvoiceGenerationService::class)->generateForCustomer($this->customer, Carbon::parse('2026-06-15'));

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

        $invoice = app(InvoiceGenerationService::class)->generateForCustomer($this->customer, Carbon::parse('2026-06-15'))->first();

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
        $service->generateForCustomer($this->customer, Carbon::parse('2026-06-15'));
        // Bulan berikutnya -- masih ada invoice baru (baris sewa Juli),
        // TAPI baris handling masuk TIDAK boleh muncul lagi (movement IN
        // yang sama sudah ditagih handling-nya).
        $second = $service->generateForCustomer($this->customer, Carbon::parse('2026-07-15'));

        $this->assertCount(1, $second);
        $this->assertSame(0, $second->first()->lines()->where('deskripsi', 'like', 'Handling%')->count());
    }
}
