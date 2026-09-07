<?php

namespace Tests\Feature;

use App\CageStatus;
use App\Models\BillingPeriod;
use App\Models\Cage;
use App\Models\Customer;
use App\Models\InboundOrder;
use App\Models\Invoice;
use App\Models\PalletType;
use App\Models\Product;
use App\Models\RateCard;
use App\Models\StockMovement;
use App\RateCardMethod;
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
            'metode' => RateCardMethod::PER_PALET_PERIODE->value,
            'tarif' => 150000,
            'minimum' => 0,
            'biaya_handling' => 0,
        ]);

        // 3 Juni = hari ke-29 dari 5 Mei -- masih periode 1.
        $invoices = app(InvoiceGenerationService::class)->generateForCustomer($this->customer, Carbon::parse('2026-06-03'));

        $this->assertCount(1, $invoices);
        $invoice = $invoices->first();
        $this->assertSame(RateCardMethod::PER_PALET_PERIODE->value, $invoice->metode);
        $this->assertSame(1, $invoice->lines()->count());
        $this->assertEquals(150000, $invoice->subtotal);
        $this->assertEquals(150000, $invoice->total);

        $billingPeriod = BillingPeriod::where('cage_id', $cage->id)->where('periode_ke', 1)->firstOrFail();
        $this->assertTrue($billingPeriod->tgl_mulai->isSameDay(Carbon::parse('2026-05-05')));
        $this->assertTrue($billingPeriod->tgl_selesai->isSameDay(Carbon::parse('2026-06-03')));
    }

    public function test_per_palet_periode_bills_second_period_once_day_30_reached_and_first_period_not_rebilled(): void
    {
        $cage = $this->makeCage();
        RateCard::create([
            'customer_id' => $this->customer->id,
            'product_id' => null,
            'metode' => RateCardMethod::PER_PALET_PERIODE->value,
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
            'metode' => RateCardMethod::PER_PALET_PERIODE->value,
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
            'metode' => RateCardMethod::PER_PALET_PERIODE->value,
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
            'metode' => RateCardMethod::PER_PALET_PERIODE->value,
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
            'metode' => RateCardMethod::PER_KG_PERIODE->value,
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
            'metode' => RateCardMethod::PER_PALET_PERIODE->value,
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
            'metode' => RateCardMethod::PER_KG_HARI->value,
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
            'metode' => RateCardMethod::PER_KG_HARI->value,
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
}
