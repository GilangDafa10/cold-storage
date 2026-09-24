<?php

namespace Tests\Feature;

use App\CageStatus;
use App\Models\Cage;
use App\Models\CageAsset;
use App\Models\Customer;
use App\Models\InboundOrder;
use App\Models\Invoice;
use App\Models\OutboundLine;
use App\Models\OutboundOrder;
use App\Models\PalletType;
use App\Models\Pick;
use App\Models\PricingType;
use App\Models\Product;
use App\Models\RateCard;
use App\Models\StockMovement;
use App\Models\User;
use App\Services\InvoiceGenerationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/**
 * Billing C10: FIXTURE EMAS spek 9.3a lewat JALUR NYATA -- data di database
 * (cage, movement IN/OUT, pick + gate-out), lalu Pratinjau dan Generate --
 * bukan hanya BillingCalculator murni (itu di tests/Unit/BillingCalculatorTest).
 *
 * Tarif Storage - KG Daily Rp 20/kg/hari, minimum 10 hari, September 2026.
 * Setiap palet masuk 1 September (sehingga bulan tagihan = seluruh masa simpan
 * dan tidak ada bulan sebelumnya yang harus di-generate lebih dulu).
 *
 * CATATAN: acceptance §18 no. 18 (uji banding penuh Rp 4.404.000 terhadap sheet
 * "Tagihan" lama) TIDAK terverifikasi -- sheet-nya tidak tersedia. Test ini
 * adalah pengganti terbatas: fixture angka dari spek 9.3a saja.
 */
class FixtureEmasSpekTest extends TestCase
{
    use RefreshDatabase;

    private Customer $customer;

    private Product $product;

    private int $n = 0;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow('2026-10-05 09:00:00');
        $this->actingAs(User::factory()->supervisor()->create());
        $this->customer = Customer::create(['kode' => 'FX', 'nama' => 'PT Fixture']);
        $this->product = Product::create(['customer_id' => $this->customer->id, 'kode' => 'HQ 45', 'deskripsi' => 'x', 'uom' => 'dus']);
        RateCard::create([
            'customer_id' => $this->customer->id, 'product_id' => null,
            'pricing_type_id' => PricingType::where('nama', 'Storage - KG Daily')->value('id'), 'tarif' => 20, 'minimum' => 0, 'biaya_handling' => 0,
        ]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    /** @param  array<int, array{0: string, 1: float}>  $keluar  [[tanggal gate-out, kg], ...] */
    private function palet(string $nama, float $kg, array $keluar = []): Cage
    {
        $n = ++$this->n;
        $pallet = PalletType::firstOrCreate(['nama' => 'P'], ['tare_kg' => 20]);
        $asset = CageAsset::create(['kode' => "F-{$nama}", 'barcode' => "F-{$nama}-{$n}", 'pallet_type_id' => $pallet->id]);
        $order = InboundOrder::create(['customer_id' => $this->customer->id, 'tanggal' => '2026-09-01']);
        $cage = Cage::create([
            'cage_asset_id' => $asset->id, 'inbound_id' => $order->id, 'product_id' => $this->product->id, 'customer_id' => $this->customer->id,
            'jumlah_dus_awal' => 10, 'jumlah_dus_sisa' => 10, 'pallet_type_id' => $pallet->id, 'gross_kg' => $kg + 20, 'tare_kg' => 20, 'net_kg' => $kg,
            'lot_no' => 'L', 'status' => CageStatus::STORED, 'stock_status' => 'Normal', 'tgl_masuk' => '2026-09-01',
        ]);
        StockMovement::create(['cage_id' => $cage->id, 'tipe' => 'IN', 'dus' => 10, 'net_kg' => $kg, 'tanggal' => '2026-09-01']);

        foreach ($keluar as [$tanggal, $kgKeluar]) {
            $ob = OutboundOrder::create(['customer_id' => $this->customer->id, 'tanggal' => $tanggal]);
            $line = OutboundLine::create(['outbound_id' => $ob->id, 'product_id' => $this->product->id, 'qty_diminta' => 1, 'uom' => 'dus']);
            $pick = Pick::create(['outbound_id' => $ob->id, 'outbound_line_id' => $line->id, 'cage_id' => $cage->id, 'dus_rencana' => 1, 'picked_at' => "{$tanggal} 08:00:00", 'gateout_at' => "{$tanggal} 15:00:00"]);
            StockMovement::create(['cage_id' => $cage->id, 'tipe' => 'OUT', 'dus' => 1, 'net_kg' => $kgKeluar, 'tanggal' => $tanggal, 'ref_type' => 'pick', 'ref_id' => $pick->id]);
        }

        return $cage;
    }

    private function fixtureLima(): void
    {
        $this->palet('004', 800);                                  // tersimpan penuh -> 30 hari
        $this->palet('002', 700, [['2026-09-02', 700]]);           // keluar 2 Sep  -> 2 hari, floor 10
        $this->palet('009', 800, [['2026-09-04', 800]]);           // keluar 4 Sep  -> floor 10
        $this->palet('017', 700, [['2026-09-08', 700]]);           // keluar 8 Sep  -> floor 10
        $this->palet('001', 700, [['2026-09-12', 700]]);           // keluar 12 Sep -> 12 hari
    }

    public function test_preview_of_the_five_pallets_is_exactly_1088000_matching_spec_9_3a(): void
    {
        $this->fixtureLima();

        $p = app(InvoiceGenerationService::class)->previewForCustomer($this->customer, Carbon::parse('2026-09-15'));

        $jumlah = collect($p['lines'])->pluck('jumlah')->map(fn ($j) => (float) $j)->sort()->values()->all();

        $this->assertSame([140000.0, 140000.0, 160000.0, 168000.0, 480000.0], $jumlah);
        $this->assertSame(1088000.0, (float) $p['subtotal'], 'angka dari spek 9.3a');
        $this->assertNull($p['blocked']);
        $this->assertCount(5, $p['lines']);
    }

    public function test_generate_creates_the_same_1088000_in_one_monthly_invoice(): void
    {
        $this->fixtureLima();

        $invoice = app(InvoiceGenerationService::class)->generateForCustomer($this->customer, Carbon::parse('2026-09-15'))->first();

        $this->assertSame(1088000.0, (float) $invoice->subtotal);
        $this->assertSame('FX-202609', $invoice->billing_reference);
        $this->assertSame('2026-09-30', $invoice->tanggal->toDateString());
        $this->assertSame(5, $invoice->lines()->count());
        // hari per palet: 30 (tersimpan), 10, 10, 10 (floor), 12
        $this->assertEquals([10, 10, 10, 12, 30], $invoice->lines->pluck('hari')->sort()->values()->all());
    }

    public function test_palet_016_two_partial_exits_are_two_separate_lines_40000_and_80000(): void
    {
        $this->palet('016', 600, [['2026-09-02', 200], ['2026-09-08', 400]]);

        $p = app(InvoiceGenerationService::class)->previewForCustomer($this->customer, Carbon::parse('2026-09-15'));

        $this->assertSame([40000.0, 80000.0], collect($p['lines'])->pluck('jumlah')->map(fn ($j) => (float) $j)->sort()->values()->all());
        $this->assertCount(2, $p['lines'], 'keluar seluruhnya dalam bulan itu: tanpa baris simpan');
    }

    public function test_full_fixture_with_016_totals_1208000_and_generating_twice_never_double_bills(): void
    {
        $this->fixtureLima();
        $this->palet('016', 600, [['2026-09-02', 200], ['2026-09-08', 400]]);
        $service = app(InvoiceGenerationService::class);

        $pertama = $service->generateForCustomer($this->customer, Carbon::parse('2026-09-15'));
        $kedua = $service->generateForCustomer($this->customer, Carbon::parse('2026-09-15'));

        $this->assertSame(1208000.0, (float) $pertama->first()->subtotal, '1.088.000 + 40.000 + 80.000');
        $this->assertCount(0, $kedua, 'generate ulang: tidak ada baris dobel');
        $this->assertSame(1, Invoice::count());
        $this->assertSame(7, $pertama->first()->lines()->count());
    }

    public function test_rolling_month_masuk_10_mei_keluar_15_juni_is_one_month_plus_6_days_when_billed_in_one_go(): void
    {
        $c = Customer::create(['kode' => 'RM', 'nama' => 'PT Rolling']);
        $p = Product::create(['customer_id' => $c->id, 'kode' => 'R1', 'deskripsi' => 'x', 'uom' => 'dus']);
        RateCard::create(['customer_id' => $c->id, 'product_id' => null, 'pricing_type_id' => PricingType::where('nama', 'Storage - Pallet')->value('id'), 'tarif' => 150000, 'minimum' => 0, 'biaya_handling' => 0]);
        $pallet = PalletType::firstOrCreate(['nama' => 'P'], ['tare_kg' => 20]);
        $asset = CageAsset::create(['kode' => 'F-RM', 'barcode' => 'F-RM', 'pallet_type_id' => $pallet->id]);
        $order = InboundOrder::create(['customer_id' => $c->id, 'tanggal' => '2026-05-10']);
        Cage::create([
            'cage_asset_id' => $asset->id, 'inbound_id' => $order->id, 'product_id' => $p->id, 'customer_id' => $c->id,
            'jumlah_dus_awal' => 1, 'jumlah_dus_sisa' => 0, 'pallet_type_id' => $pallet->id, 'gross_kg' => 120, 'tare_kg' => 20, 'net_kg' => 100,
            'lot_no' => 'L', 'status' => CageStatus::OUT, 'stock_status' => 'Normal', 'tgl_masuk' => '2026-05-10', 'tgl_keluar' => '2026-06-15',
        ]);

        // Sekali tagih untuk Juni (strict: false = impor/uji; alur bulanan berurutan melewati R9).
        $invoice = app(InvoiceGenerationService::class)->generateForCustomer($c, Carbon::parse('2026-06-15'), strict: false)->first();

        $jenis = $invoice->lines->pluck('jenis_baris')->all();
        $this->assertSame(['sewa_bulan_penuh', 'sewa_sisa_hari'], $jenis);
        $this->assertSame(150000.0, (float) $invoice->lines[0]->jumlah);
        $this->assertSame(6, $invoice->lines[1]->hari, '10 Mei-9 Jun = 1 bulan; 10-15 Jun = 6 hari (konfirmasi user)');
        $this->assertSame(30000.0, (float) $invoice->lines[1]->jumlah, '6 hari x 150.000/30, tanpa minimum');
    }
}
