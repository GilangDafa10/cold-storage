<?php

namespace Tests\Feature;

use App\CageStatus;
use App\Models\BillingPeriod;
use App\Models\Cage;
use App\Models\CageAsset;
use App\Models\Customer;
use App\Models\InboundOrder;
use App\Models\Invoice;
use App\Models\OutboundOrder;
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
        $cageAsset = CageAsset::create(['kode' => "CG-TEST-{$seq}", 'barcode' => "CG-TEST-{$seq}", 'pallet_type_id' => $palletType->id]);

        return Cage::create(array_merge([
            'cage_asset_id' => $cageAsset->id,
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
        // tgl_masuk default 5 Mei, generate 15 Juni -- effectiveEnd = akhir
        // Juni (30 Juni). Rolling dari 5 Mei: bulan 1 = 5 Mei-4 Juni (lump
        // sum penuh), sisa 5-30 Juni = 26 hari remainder (Gap 2).
        $cage = $this->makeCage();
        RateCard::create([
            'customer_id' => $this->customer->id,
            'product_id' => null,
            'pricing_type_id' => $this->pricingTypeId('Storage - Pallet'),
            'tarif' => 150000,
            'minimum' => 0,
            'biaya_handling' => 0,
        ]);

        $invoices = app(InvoiceGenerationService::class)->generateForCustomer($this->customer, Carbon::parse('2026-06-15'));

        $this->assertCount(1, $invoices);
        $invoice = $invoices->first();
        $this->assertSame('Sewa Bulanan', $invoice->metode);
        $this->assertSame(2, $invoice->lines()->count());
        $expectedTotal = 150000 + round(150000 / 30 * 26, 2);
        $this->assertEqualsWithDelta($expectedTotal, (float) $invoice->subtotal, 0.01);
        // PPN otomatis (P2-3): total = subtotal + round(12% x round(11/12 x subtotal)).
        $expectedPpn = round(round($expectedTotal * 11 / 12) * 0.12);
        $this->assertEqualsWithDelta(round($expectedTotal + $expectedPpn), (float) $invoice->total, 0.01);

        $bulanPeriod = BillingPeriod::where('cage_id', $cage->id)->whereDate('tgl_mulai', '2026-05-05')->firstOrFail();
        $this->assertTrue($bulanPeriod->tgl_selesai->isSameDay(Carbon::parse('2026-06-04')));

        $remainderPeriod = BillingPeriod::where('cage_id', $cage->id)->whereDate('tgl_mulai', '2026-06-05')->firstOrFail();
        $this->assertTrue($remainderPeriod->tgl_selesai->isSameDay(Carbon::parse('2026-06-30')));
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
            'pricing_type_id' => $this->pricingTypeId('Storage - Pallet'), 'tarif' => 150000, 'minimum' => 0, 'biaya_handling' => 0,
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
            'pricing_type_id' => $this->pricingTypeId('Storage - Pallet'),
            'tarif' => 150000,
            'minimum' => 0,
            'biaya_handling' => 0,
        ]);

        $service = app(InvoiceGenerationService::class);

        // Run 1 (15 Juni): bulan 1 penuh (5Mei-4Jun) + remainder 5-30Jun
        // (26 hari) -> 2 baris billing_periods.
        $service->generateForCustomer($this->customer, Carbon::parse('2026-06-15'));
        $this->assertSame(2, BillingPeriod::where('cage_id', $cage->id)->count());

        // Run 2 (15 Juli) -- harus munculkan tagihan BARU (lanjutan dari
        // cursor 30 Juni), Juni yang sudah tertagih TIDAK boleh dobel.
        $invoices = $service->generateForCustomer($this->customer, Carbon::parse('2026-07-15'));

        $this->assertCount(1, $invoices);
        $this->assertSame(1, $invoices->first()->lines()->count());
        $this->assertDatabaseHas('billing_periods', ['cage_id' => $cage->id, 'tgl_mulai' => '2026-07-01 00:00:00']);
        $this->assertSame(3, BillingPeriod::where('cage_id', $cage->id)->count(), 'run 1 (2 baris) + run 2 (1 baris remainder baru) = 3, tidak ada yang dobel');
    }

    public function test_regenerating_same_month_does_not_duplicate_billing(): void
    {
        $this->makeCage();
        RateCard::create([
            'customer_id' => $this->customer->id,
            'product_id' => null,
            'pricing_type_id' => $this->pricingTypeId('Storage - Pallet'),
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
        // Cage keluar di tengah bulan tetap ditagih -- tidak ada refund.
        // tgl_masuk 5 Mei, keluar 10 Juni: bulan 1 penuh (5Mei-4Jun) +
        // remainder 5-10 Juni (6 hari, dibatasi tgl_keluar, BUKAN sampai
        // akhir bulan kalender).
        $this->makeCage([
            'status' => CageStatus::OUT->value, 'jumlah_dus_sisa' => 0, 'net_kg' => 0, 'location_id' => null,
            'tgl_keluar' => Carbon::parse('2026-06-10'),
        ]);
        RateCard::create([
            'customer_id' => $this->customer->id,
            'product_id' => null,
            'pricing_type_id' => $this->pricingTypeId('Storage - Pallet'),
            'tarif' => 150000,
            'minimum' => 0,
            'biaya_handling' => 0,
        ]);

        $invoices = app(InvoiceGenerationService::class)->generateForCustomer($this->customer, Carbon::parse('2026-06-15'));

        $this->assertCount(1, $invoices);
        $expectedTotal = 150000 + round(150000 / 30 * 6, 2);
        $this->assertEqualsWithDelta($expectedTotal, (float) $invoices->first()->subtotal, 0.01);
    }

    /**
     * Revisi P0 Item 3 Gap 2 (2026-09-22): perilaku ini BERUBAH dari versi
     * lama (calendar-aligned) -- dulu kalau admin lupa generate untuk bulan
     * cage-nya masih aktif, dan baru generate jauh belakangan setelah cage
     * keluar, cage itu TIDAK PERNAH tertagih sama sekali (bug tersembunyi
     * di algoritma lama). Algoritma rolling+cursor yang baru justru
     * MENGEJAR tunggakan itu dengan benar, terlepas kapan generate
     * dijalankan -- cage keluar 20 Mei, belum pernah ditagih sama sekali,
     * generate di September tetap menagih 5-20 Mei (16 hari, belum sampai
     * 1 bulan penuh -- masih remainder harian) secara akurat.
     */
    public function test_cage_that_left_before_ever_being_billed_still_gets_caught_up_later(): void
    {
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
            'pricing_type_id' => $this->pricingTypeId('Storage - Pallet'),
            'tarif' => 150000,
            'minimum' => 0,
            'biaya_handling' => 0,
        ]);

        $invoices = app(InvoiceGenerationService::class)->generateForCustomer($this->customer, Carbon::parse('2026-09-07'));

        $this->assertCount(1, $invoices);
        $this->assertSame(1, $invoices->first()->lines()->count(), 'belum sampai 1 bulan penuh (5-20 Mei = 16 hari) -- cuma 1 baris remainder, bukan baris bulan');
        $this->assertEquals(round(150000 / 30 * 16, 2), (float) $invoices->first()->subtotal);
        $this->assertSame(1, BillingPeriod::where('cage_id', $cage->id)->count());

        // Generate LAGI setelahnya harus kosong -- sudah tertagih tuntas
        // sampai tgl_keluar, tidak ada yang tersisa untuk dikejar lagi.
        $second = app(InvoiceGenerationService::class)->generateForCustomer($this->customer, Carbon::parse('2026-10-01'));
        $this->assertCount(0, $second);
    }

    public function test_per_kg_periode_bills_based_on_current_net_kg(): void
    {
        // tgl_masuk default 5 Mei, generate 15 Juni -- effectiveEnd = akhir
        // Juni (30 Juni). Itu menutupi 1 bulan penuh (5 Mei-4 Juni) + sisa
        // 26 hari remainder (5-30 Juni) -- qty_basis=net_kg harus berlaku
        // konsisten di KEDUA baris (bulan penuh & remainder).
        $this->makeCage(['net_kg' => 350]);
        RateCard::create([
            'customer_id' => $this->customer->id,
            'product_id' => null,
            'pricing_type_id' => $this->pricingTypeId('Storage - KG Monthly'),
            'tarif' => 500,
            'minimum' => 0,
            'biaya_handling' => 0,
        ]);

        $invoices = app(InvoiceGenerationService::class)->generateForCustomer($this->customer, Carbon::parse('2026-06-15'));

        $expectedBulan = 350 * 500; // 1 bulan penuh
        $expectedRemainder = round(350 * (500 / 30) * 26, 2); // 26 hari sisa
        $this->assertEqualsWithDelta($expectedBulan + $expectedRemainder, (float) $invoices->first()->subtotal, 0.01);
    }

    public function test_minimum_charge_applies_when_computed_amount_is_lower(): void
    {
        // rate_cards.minimum (floor Rupiah) berlaku ke baris "bulan penuh"
        // (1×1000 < 200000 -> di-floor ke 200000). Baris "sisa hari" TIDAK
        // ikut floor (bukan event tagih sendiri, lihat komentar di
        // planCalendarMonthLines()) -- dites terpisah di sini supaya jelas
        // yang mana yang di-floor dan yang mana yang tidak.
        $this->makeCage();
        RateCard::create([
            'customer_id' => $this->customer->id,
            'product_id' => null,
            'pricing_type_id' => $this->pricingTypeId('Storage - Pallet'),
            'tarif' => 1000,
            'minimum' => 200000,
            'biaya_handling' => 0,
        ]);

        $invoice = app(InvoiceGenerationService::class)->generateForCustomer($this->customer, Carbon::parse('2026-06-15'))->first();

        $bulanLine = $invoice->lines()->where('deskripsi', 'like', '%bulan penuh%')->firstOrFail();
        $remainderLine = $invoice->lines()->where('deskripsi', 'like', '%sisa%hari%')->firstOrFail();

        $this->assertEquals(200000, (float) $bulanLine->jumlah, 'baris bulan penuh harus di-floor ke minimum');
        $this->assertEquals(round(1000 / 30 * 26, 2), (float) $remainderLine->jumlah, 'baris sisa hari TIDAK ikut floor minimum');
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

        // Billing C5: pricing type sekarang PER CAGE (customer punya 2 tipe
        // storage, jadi tiap cage harus menyebut tipenya).
        $this->makeCage(['pricing_type_id' => $this->pricingTypeId('Storage - Pallet')]); // pakai $this->product (SKU1)
        $this->makeCage(['product_id' => $productB->id, 'net_kg' => 200, 'pricing_type_id' => $this->pricingTypeId('Storage - KG Monthly')]);

        RateCard::create([
            'customer_id' => $this->customer->id,
            'product_id' => $this->product->id,
            'pricing_type_id' => $this->pricingTypeId('Storage - Pallet'),
            'tarif' => 150000,
            'minimum' => 0,
            'biaya_handling' => 0,
        ]);
        RateCard::create([
            'customer_id' => $this->customer->id,
            'product_id' => $productB->id,
            'pricing_type_id' => $this->pricingTypeId('Storage - KG Monthly'),
            'tarif' => 500,
            'minimum' => 0,
            'biaya_handling' => 0,
        ]);

        $invoices = app(InvoiceGenerationService::class)->generateForCustomer($this->customer, Carbon::parse('2026-06-15'));

        $this->assertCount(1, $invoices, 'kedua pricing type period_based harus digabung jadi satu invoice, bukan dua');
        $invoice = $invoices->first();
        // Masing-masing cage bisa hasilkan sampai 2 baris (bulan penuh +
        // sisa hari, Gap 2) -- fokus test ini KONSOLIDASI-nya (1 invoice,
        // bukan 2), bukan rincian bulan/hari per cage (sudah dites
        // tersendiri di test lain).
        $this->assertSame(4, $invoice->lines()->count());

        $expectedCage1 = 150000 + round(150000 / 30 * 26, 2); // Per Palet, flat
        $expectedCage2 = (200 * 500) + round(200 * (500 / 30) * 26, 2); // Per Kg, net_kg
        $this->assertEqualsWithDelta($expectedCage1 + $expectedCage2, (float) $invoice->subtotal, 0.01);
    }

    public function test_per_kg_hari_produces_one_line_per_pick_event_not_aggregated(): void
    {
        $cage = $this->makeCage();
        RateCard::create([
            'customer_id' => $this->customer->id,
            'product_id' => null,
            'pricing_type_id' => $this->pricingTypeId('Storage - KG Daily'),
            'tarif' => 100,
            'minimum' => 0,
            'biaya_handling' => 0,
        ]);

        // Satu cage keluar 3x (prd.md §13 acceptance item) -- masing-masing
        // net_kg & tanggal keluar beda, jadi jumlah hari beda pula. Movement
        // pertama (5 hari aktual) DI-FLOOR ke minimum_hari default 10 (Gap 1,
        // spec v1.8 §9.3a) -- dua movement lain sudah >= 10 hari, tidak
        // terpengaruh floor.
        StockMovement::create(['cage_id' => $cage->id, 'tipe' => 'OUT', 'dus' => 5, 'net_kg' => 100, 'tanggal' => '2026-05-10']); // 5 hari aktual -> floor ke 10
        StockMovement::create(['cage_id' => $cage->id, 'tipe' => 'OUT', 'dus' => 5, 'net_kg' => 100, 'tanggal' => '2026-05-20']); // 15 hari
        StockMovement::create(['cage_id' => $cage->id, 'tipe' => 'OUT', 'dus' => 10, 'net_kg' => 200, 'tanggal' => '2026-06-01']); // 27 hari

        $invoices = app(InvoiceGenerationService::class)->generateForCustomer($this->customer, Carbon::parse('2026-06-03'));

        $this->assertCount(1, $invoices);
        $invoice = $invoices->first();
        $this->assertSame(3, $invoice->lines()->count(), 'satu cage keluar 3x harus jadi 3 baris tagihan berbeda (prd.md §13)');

        $jumlahs = $invoice->lines()->pluck('jumlah')->sort()->values();
        $this->assertEquals([100000.0, 150000.0, 540000.0], $jumlahs->map(fn ($j) => (float) $j)->all());
    }

    public function test_per_kg_hari_does_not_rebill_already_invoiced_movement(): void
    {
        $cage = $this->makeCage();
        RateCard::create([
            'customer_id' => $this->customer->id,
            'product_id' => null,
            'pricing_type_id' => $this->pricingTypeId('Storage - KG Daily'),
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
     * Revisi P0 Item 3 Gap 1 (2026-09-22, spec v1.8 §9.3a, checklist §18):
     * "Palet keluar setelah 3 hari -> tetap tertagih 10 hari" -- minimum_hari
     * default 10 kalau pricing type tidak set nilai eksplisit (seeder Item 4
     * tidak mengisi minimum_hari sama sekali, jadi ini juga membuktikan
     * fallback default-nya jalan).
     */
    public function test_per_kg_hari_floors_days_to_pricing_type_minimum_hari_default_10(): void
    {
        $cage = $this->makeCage(['tgl_masuk' => Carbon::parse('2026-05-01')]);
        RateCard::create([
            'customer_id' => $this->customer->id,
            'product_id' => null,
            'pricing_type_id' => $this->pricingTypeId('Storage - KG Daily'),
            'tarif' => 100,
            'minimum' => 0,
            'biaya_handling' => 0,
        ]);

        // Keluar 3 hari setelah masuk (4 Mei) -- harus dihitung sebagai 10
        // hari, bukan 3.
        StockMovement::create(['cage_id' => $cage->id, 'tipe' => 'OUT', 'dus' => 5, 'net_kg' => 100, 'tanggal' => '2026-05-04']);

        $invoice = app(InvoiceGenerationService::class)->generateForCustomer($this->customer, Carbon::parse('2026-05-10'))->first();

        $this->assertEquals(100 * 10 * 100, (float) $invoice->lines()->first()->jumlah, 'harus pakai minimum 10 hari, bukan 3 hari aktual');
        $this->assertStringContainsString('10 hari', $invoice->lines()->first()->deskripsi);
    }

    public function test_per_kg_hari_does_not_apply_minimum_hari_when_actual_days_exceed_it(): void
    {
        $cage = $this->makeCage(['tgl_masuk' => Carbon::parse('2026-05-01')]);
        RateCard::create([
            'customer_id' => $this->customer->id,
            'product_id' => null,
            'pricing_type_id' => $this->pricingTypeId('Storage - KG Daily'),
            'tarif' => 100,
            'minimum' => 0,
            'biaya_handling' => 0,
        ]);

        // Keluar 15 hari setelah masuk -- sudah melewati minimum 10 hari,
        // harus pakai hari aktual (15), bukan di-floor turun ke 10.
        StockMovement::create(['cage_id' => $cage->id, 'tipe' => 'OUT', 'dus' => 5, 'net_kg' => 100, 'tanggal' => '2026-05-16']);

        $invoice = app(InvoiceGenerationService::class)->generateForCustomer($this->customer, Carbon::parse('2026-05-20'))->first();

        $this->assertEquals(100 * 15 * 100, (float) $invoice->lines()->first()->jumlah);
    }

    public function test_per_kg_hari_respects_custom_minimum_hari_set_on_pricing_type(): void
    {
        $pricingType = PricingType::where('nama', 'Storage - KG Daily')->firstOrFail();
        $pricingType->update(['minimum_hari' => 5]);

        $cage = $this->makeCage(['tgl_masuk' => Carbon::parse('2026-05-01')]);
        RateCard::create([
            'customer_id' => $this->customer->id,
            'product_id' => null,
            'pricing_type_id' => $pricingType->id,
            'tarif' => 100,
            'minimum' => 0,
            'biaya_handling' => 0,
        ]);

        // Keluar 2 hari setelah masuk -- admin sudah set minimum_hari
        // custom ke 5 (bukan default 10), harus pakai 5.
        StockMovement::create(['cage_id' => $cage->id, 'tipe' => 'OUT', 'dus' => 5, 'net_kg' => 100, 'tanggal' => '2026-05-03']);

        $invoice = app(InvoiceGenerationService::class)->generateForCustomer($this->customer, Carbon::parse('2026-05-10'))->first();

        $this->assertEquals(100 * 5 * 100, (float) $invoice->lines()->first()->jumlah);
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
            'pricing_type_id' => $this->pricingTypeId('Storage - Pallet'),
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
            'pricing_type_id' => $this->pricingTypeId('Storage - KG Daily'),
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
            'pricing_type_id' => $this->pricingTypeId('Storage - Pallet'),
            'tarif' => 150000,
            'minimum' => 0,
            'biaya_handling' => 0,
        ]);
        StockMovement::create(['cage_id' => $cage->id, 'tipe' => 'IN', 'dus' => 20, 'net_kg' => 400, 'tanggal' => '2026-05-05']);

        $invoice = app(InvoiceGenerationService::class)->generateForCustomer($this->customer, Carbon::parse('2026-06-15'))->first();

        // 2 baris sewa (bulan penuh + sisa hari, Gap 2) TAPI nol baris
        // handling, karena biaya_handling = 0.
        $this->assertSame(2, $invoice->lines()->count(), 'cuma baris sewa (bulan+sisa hari), tidak ada baris handling kalau biaya_handling = 0');
        $this->assertSame(0, $invoice->lines()->where('deskripsi', 'like', 'Handling%')->count());
    }

    public function test_handling_does_not_rebill_already_invoiced_movement(): void
    {
        $cage = $this->makeCage();
        RateCard::create([
            'customer_id' => $this->customer->id,
            'product_id' => null,
            'pricing_type_id' => $this->pricingTypeId('Storage - Pallet'),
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

    /**
     * Revisi lanjutan #15 (2026-09-23, disetujui user): Plug In & Overtime
     * -- flat qty=1 per Inbound/Outbound Order yang menandai checkbox-nya,
     * BUKAN per movement seperti Handling. Invoice SENDIRI ("Biaya
     * Transaksi"), independen dari pricing type/billing_basis apapun --
     * jadi test-test ini SENGAJA tidak bikin RateCard sama sekali.
     */
    public function test_plug_in_on_inbound_order_generates_separate_transaction_invoice(): void
    {
        $this->customer->update(['biaya_plugin' => 50000]);
        InboundOrder::create(['customer_id' => $this->customer->id, 'tanggal' => now(), 'pakai_plugin' => true]);

        $invoices = app(InvoiceGenerationService::class)->generateForCustomer($this->customer, now());

        $this->assertCount(1, $invoices);
        $invoice = $invoices->first();
        $this->assertSame('Biaya Transaksi', $invoice->metode);
        $this->assertSame(1, $invoice->lines()->count());
        $line = $invoice->lines()->firstOrFail();
        $this->assertEquals(1, $line->qty);
        $this->assertEquals(50000, (float) $line->tarif);
        $this->assertEquals(50000, (float) $line->jumlah);
        $this->assertStringContainsString('Plug In', $line->deskripsi);
    }

    public function test_overtime_on_outbound_order_is_billed_independently_from_plug_in(): void
    {
        $this->customer->update(['biaya_plugin' => 50000, 'biaya_overtime' => 75000]);
        $inbound = InboundOrder::create(['customer_id' => $this->customer->id, 'tanggal' => now(), 'pakai_plugin' => true]);
        $outbound = OutboundOrder::create(['customer_id' => $this->customer->id, 'tanggal' => now(), 'pakai_overtime' => true]);

        $invoice = app(InvoiceGenerationService::class)->generateForCustomer($this->customer, now())->first();

        $this->assertSame(2, $invoice->lines()->count(), 'plug in (inbound) + overtime (outbound) = 2 baris terpisah');
        $this->assertTrue($invoice->lines()->where('deskripsi', 'like', "%Plug In%{$inbound->no}%")->exists());
        $this->assertTrue($invoice->lines()->where('deskripsi', 'like', "%Overtime%{$outbound->no}%")->exists());
    }

    public function test_order_without_plugin_or_overtime_checked_generates_no_transaction_invoice(): void
    {
        $this->customer->update(['biaya_plugin' => 50000, 'biaya_overtime' => 75000]);
        InboundOrder::create(['customer_id' => $this->customer->id, 'tanggal' => now()]);

        $invoices = app(InvoiceGenerationService::class)->generateForCustomer($this->customer, now());

        $this->assertCount(0, $invoices, 'tidak ada checkbox yang dicentang -- tidak ada apa pun yang perlu ditagih');
    }

    /**
     * Beda sengaja dari Handling (yang tetap disembunyikan kalau Rp 0,
     * lihat test_handling_not_billed_when_rate_card_biaya_handling_is_zero)
     * -- Plug In/Overtime SELALU tampil begitu checkbox-nya tercentang,
     * walau tarifnya 0, karena ini menandai KEJADIAN spesifik yang
     * eksplisit dicatat operator (bukan biaya implisit tiap movement).
     */
    public function test_plug_in_line_still_appears_when_tarif_is_zero(): void
    {
        InboundOrder::create(['customer_id' => $this->customer->id, 'tanggal' => now(), 'pakai_plugin' => true]);

        $invoice = app(InvoiceGenerationService::class)->generateForCustomer($this->customer, now())->first();

        $this->assertSame(1, $invoice->lines()->count());
        $this->assertEquals(0, (float) $invoice->lines()->firstOrFail()->jumlah);
    }

    public function test_plugin_overtime_does_not_rebill_already_invoiced_order(): void
    {
        $this->customer->update(['biaya_plugin' => 50000]);
        $order = InboundOrder::create(['customer_id' => $this->customer->id, 'tanggal' => now(), 'pakai_plugin' => true]);

        $service = app(InvoiceGenerationService::class);
        $first = $service->generateForCustomer($this->customer, now());
        $this->assertCount(1, $first);

        $order->refresh();
        $this->assertNotNull($order->plugin_invoice_line_id, 'penanda idempotensi harus terisi setelah ditagih');

        $second = $service->generateForCustomer($this->customer, now());
        $this->assertCount(0, $second, 'order yang sama tidak boleh ditagih dua kali');
    }
}
