<?php

namespace Tests\Feature;

use App\CageStatus;
use App\Models\BillingPeriod;
use App\Models\Cage;
use App\Models\CageAsset;
use App\Models\Customer;
use App\Models\InboundOrder;
use App\Models\Invoice;
use App\Models\InvoiceLine;
use App\Models\PalletType;
use App\Models\PricingType;
use App\Models\Product;
use App\Models\RateCard;
use App\Models\StockMovement;
use App\Services\Billing\LedgerKey;
use App\Services\InvoiceGenerationService;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Billing C4: ledger_key UNIQUE mencegah dobel-tagih di level database.
 */
class LedgerAntiDobelTest extends TestCase
{
    use RefreshDatabase;

    private Customer $customer;

    private Product $product;

    protected function setUp(): void
    {
        parent::setUp();

        $this->customer = Customer::create(['kode' => 'C1', 'nama' => 'PT Uji']);
        $this->product = Product::create(['customer_id' => $this->customer->id, 'kode' => 'SKU1', 'deskripsi' => 'x', 'uom' => 'dus']);
    }

    private function cage(): Cage
    {
        $pallet = PalletType::create(['nama' => 'P', 'tare_kg' => 20]);
        $asset = CageAsset::create(['kode' => 'A-0001', 'barcode' => 'A-0001', 'pallet_type_id' => $pallet->id]);
        $order = InboundOrder::create(['customer_id' => $this->customer->id, 'tanggal' => '2026-05-05']);

        return Cage::create([
            'cage_asset_id' => $asset->id, 'inbound_id' => $order->id, 'product_id' => $this->product->id, 'customer_id' => $this->customer->id,
            'jumlah_dus_awal' => 20, 'jumlah_dus_sisa' => 20, 'pallet_type_id' => $pallet->id, 'gross_kg' => 420, 'tare_kg' => 20, 'net_kg' => 400,
            'lot_no' => 'L', 'status' => CageStatus::STORED, 'stock_status' => 'Normal', 'tgl_masuk' => '2026-05-05',
        ]);
    }

    private function rate(string $type, float $handling = 0): void
    {
        RateCard::create([
            'customer_id' => $this->customer->id, 'product_id' => null, 'pricing_type_id' => PricingType::where('nama', $type)->value('id'),
            'tarif' => 100, 'minimum' => 0, 'biaya_handling' => $handling,
        ]);
    }

    private function generate(string $asOf)
    {
        return app(InvoiceGenerationService::class)->generateForCustomer($this->customer, Carbon::parse($asOf));
    }

    private function invoiceHeader(): Invoice
    {
        return Invoice::create([
            'customer_id' => $this->customer->id, 'metode' => 'x', 'periode_awal' => now(), 'periode_akhir' => now(),
            'subtotal' => 0, 'diskon' => 0, 'ppn' => 0, 'total' => 0, 'status' => 'draft', 'ppn_auto' => false,
        ]);
    }

    private function line(Invoice $inv, ?string $key): InvoiceLine
    {
        return InvoiceLine::create(['invoice_id' => $inv->id, 'deskripsi' => 'x', 'qty' => 1, 'satuan' => 'item', 'tarif' => 1, 'jumlah' => 1, 'ledger_key' => $key]);
    }

    public function test_database_rejects_two_lines_with_the_same_ledger_key(): void
    {
        $inv = $this->invoiceHeader();
        $this->line($inv, 'sewa|cage:1|sewa_bulan_penuh|2026-05-05');

        $this->expectException(UniqueConstraintViolationException::class);
        $this->line($inv, 'sewa|cage:1|sewa_bulan_penuh|2026-05-05');
    }

    public function test_manual_lines_with_null_key_never_collide(): void
    {
        $inv = $this->invoiceHeader();

        $this->line($inv, null);
        $this->line($inv, null);

        $this->assertSame(2, $inv->lines()->count());
    }

    public function test_monthly_lines_without_movement_are_protected_the_null_hole_is_closed(): void
    {
        // baris sewa bulanan TIDAK punya stock_movement_id (NULL) -- justru yang dulu lolos dari index gabungan
        $this->cage();
        $this->rate('Storage - Pallet');
        $invoice = $this->generate('2026-06-15')->first();
        $bulan = $invoice->lines()->where('jenis_baris', 'sewa_bulan_penuh')->firstOrFail();

        $this->assertNull($bulan->stock_movement_id);
        $this->assertNotNull($bulan->ledger_key);

        $this->expectException(UniqueConstraintViolationException::class);
        $this->line($invoice, $bulan->ledger_key);
    }

    public function test_second_generate_creates_no_duplicate_lines(): void
    {
        $this->cage();
        $this->rate('Storage - Pallet');

        $pertama = $this->generate('2026-06-15');
        $kedua = $this->generate('2026-06-15');

        $this->assertCount(1, $pertama);
        $this->assertCount(0, $kedua);
        $this->assertSame(1, Invoice::count());
        $this->assertSame(2, InvoiceLine::count());
    }

    public function test_source_already_billed_elsewhere_is_skipped_not_a_500_and_side_effects_are_skipped(): void
    {
        $cage = $this->cage();
        $this->rate('Storage - Pallet');
        $this->generate('2026-06-15');

        // Simulasikan proses lain yang menagih sumber yang sama SESAAT sebelum
        // insert: buang semua penanda idempotensi lama (kursor + billing_period)
        // sehingga perencanaan menghasilkan baris yang SAMA lagi -- hanya
        // ledger_key di database yang tersisa sebagai penjaga.
        $cage->update(['tgl_tertagih_sampai' => null]);
        BillingPeriod::query()->delete();
        $service = app(InvoiceGenerationService::class);

        $hasil = $service->generateForCustomer($this->customer, Carbon::parse('2026-06-15'));

        $this->assertCount(0, $hasil, 'semua baris sudah ditagih -> tidak ada invoice kosong');
        $this->assertSame(2, $service->skippedCount);
        $this->assertSame(1, Invoice::count());
        $this->assertSame(2, InvoiceLine::count());
        $this->assertNull($cage->fresh()->tgl_tertagih_sampai, 'kursor TIDAK maju oleh baris yang dilewati');
        $this->assertSame(0, BillingPeriod::count());
    }

    public function test_partially_duplicate_plan_keeps_only_new_lines(): void
    {
        $cage = $this->cage();
        $this->rate('Storage - Pallet');
        $this->generate('2026-06-15'); // bulan penuh 5 Mei-4 Jun + sisa 5-30 Jun

        // buang hanya baris sisa (dan penandanya) -> generate ulang harus membuat
        // sisa lagi, sedangkan bulan penuh (kunci sama) dilewati bila ikut terencana
        InvoiceLine::where('jenis_baris', 'sewa_sisa_hari')->delete();
        $cage->update(['tgl_tertagih_sampai' => '2026-05-04']);
        BillingPeriod::query()->delete();
        $service = app(InvoiceGenerationService::class);

        $hasil = $service->generateForCustomer($this->customer, Carbon::parse('2026-06-15'));

        $this->assertCount(1, $hasil);
        $this->assertSame(1, $service->skippedCount, 'bulan penuh sudah ditagih');
        // Billing C7: baris baru DITAMBAHKAN ke invoice Draft bulan itu (bukan invoice baru).
        $this->assertTrue($service->appendedToExisting);
        $this->assertSame(1, Invoice::count());
        $this->assertSame(['sewa_bulan_penuh', 'sewa_sisa_hari'], $hasil->first()->lines()->orderBy('id')->pluck('jenis_baris')->all());
        $this->assertSame('2026-06-30', $cage->fresh()->tgl_tertagih_sampai->toDateString());
    }

    public function test_daily_line_is_keyed_by_movement(): void
    {
        $cage = $this->cage();
        $this->rate('Storage - KG Daily');
        $out = StockMovement::create(['cage_id' => $cage->id, 'tipe' => 'OUT', 'dus' => 1, 'net_kg' => 50, 'tanggal' => '2026-05-20']);

        $this->generate('2026-06-03');

        $this->assertContains(LedgerKey::movement($out->id, 'sewa_harian'), InvoiceLine::pluck('ledger_key')->all());
    }

    public function test_two_different_movements_of_one_cage_do_not_collide(): void
    {
        $cage = $this->cage();
        $this->rate('Storage - KG Daily');
        StockMovement::create(['cage_id' => $cage->id, 'tipe' => 'OUT', 'dus' => 1, 'net_kg' => 50, 'tanggal' => '2026-05-20']);
        StockMovement::create(['cage_id' => $cage->id, 'tipe' => 'OUT', 'dus' => 1, 'net_kg' => 60, 'tanggal' => '2026-05-25']);

        $invoice = $this->generate('2026-06-03')->first();

        $this->assertSame(2, $invoice->lines()->where('jenis_baris', 'sewa_harian')->count());
    }

    public function test_plug_in_and_overtime_keys_are_per_order_and_type(): void
    {
        $this->assertSame('order:inbound:7|plugin', LedgerKey::order('inbound', 7, 'plugin'));
        $this->assertNotSame(LedgerKey::jamOrder('inbound', 7, 'plugin', 1), LedgerKey::jamOrder('inbound', 7, 'plugin', 2), 'tipe transaksi berbeda = kunci berbeda');
        $this->assertNotSame(LedgerKey::order('inbound', 7, 'plugin'), LedgerKey::order('outbound', 7, 'plugin'));
        $this->assertNotSame(LedgerKey::order('inbound', 7, 'plugin'), LedgerKey::order('inbound', 7, 'overtime'));
    }

    public function test_pricing_type_is_not_part_of_the_key(): void
    {
        $this->assertSame(LedgerKey::periode(1, 'sewa_bulan_penuh', '2026-05-05'), LedgerKey::periode(1, 'sewa_bulan_penuh', Carbon::parse('2026-05-05')));
    }

    public function test_backfill_gives_old_lines_keys_and_leaves_duplicate_anomalies_null(): void
    {
        $inv = $this->invoiceHeader();
        $cage = $this->cage();
        foreach ([1, 2] as $i) { // dua baris lama dengan sumber yang sama (anomali)
            InvoiceLine::create(['invoice_id' => $inv->id, 'deskripsi' => 'x', 'qty' => 1, 'satuan' => 'item', 'tarif' => 1, 'jumlah' => 1,
                'jenis_baris' => 'sewa_bulan_penuh', 'cage_id' => $cage->id, 'periode_awal' => '2026-05-05']);
        }
        InvoiceLine::create(['invoice_id' => $inv->id, 'deskripsi' => 'manual', 'qty' => 1, 'satuan' => 'item', 'tarif' => 1, 'jumlah' => 1, 'manual' => true, 'jenis_baris' => 'manual']);
        DB::table('invoice_lines')->update(['ledger_key' => null]);

        $migration = require database_path('migrations/2026_09_25_030000_add_ledger_key_to_invoice_lines_table.php');
        $ref = new \ReflectionMethod($migration, 'backfill');
        $ref->setAccessible(true);
        $ref->invoke($migration);

        $keys = InvoiceLine::orderBy('id')->pluck('ledger_key')->all();
        $this->assertSame(['sewa|cage:'.$cage->id.'|sewa_bulan_penuh|2026-05-05', null, null], $keys);
    }
}
