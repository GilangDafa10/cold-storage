<?php

namespace Tests\Feature;

use App\CageStatus;
use App\Filament\Exports\EFakturInvoiceExporter;
use App\Filament\Widgets\RevenueChartWidget;
use App\Models\Cage;
use App\Models\CageAsset;
use App\Models\Customer;
use App\Models\InboundOrder;
use App\Models\Invoice;
use App\Models\PalletType;
use App\Models\PricingType;
use App\Models\Product;
use App\Models\RateCard;
use App\Models\StockMovement;
use App\Models\User;
use App\Services\InvoiceGenerationService;
use Filament\Actions\Exports\Models\Export;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Billing C7: header invoice bulanan (billing_month, billing_reference,
 * tanggal terbit = akhir bulan), satu invoice per customer per bulan.
 */
class InvoiceBulananHeaderTest extends TestCase
{
    use RefreshDatabase;

    private Customer $customer;

    private Product $product;

    private int $n = 0;

    protected function setUp(): void
    {
        parent::setUp();

        $this->actingAs(User::factory()->supervisor()->create());
        $this->customer = Customer::create(['kode' => 'BNS', 'nama' => 'PT Uji']);
        $this->product = Product::create(['customer_id' => $this->customer->id, 'kode' => 'SKU1', 'deskripsi' => 'x', 'uom' => 'dus']);
        RateCard::create([
            'customer_id' => $this->customer->id, 'product_id' => null, 'pricing_type_id' => PricingType::where('nama', 'Storage - Pallet')->value('id'),
            'tarif' => 150000, 'minimum' => 0,
        ]);
        RateCard::create([
            'customer_id' => $this->customer->id, 'product_id' => null, 'pricing_type_id' => PricingType::where('nama', 'Inbound - Pallet')->value('id'),
            'tarif' => 25000, 'minimum' => 0,
        ]);
    }

    private function cage(string $masuk = '2025-01-10'): Cage
    {
        $n = ++$this->n;
        $pallet = PalletType::firstOrCreate(['nama' => 'P'], ['tare_kg' => 20]);
        $asset = CageAsset::create(['kode' => "H-{$n}", 'barcode' => "H-{$n}", 'pallet_type_id' => $pallet->id]);
        $order = InboundOrder::create(['customer_id' => $this->customer->id, 'tanggal' => $masuk]);
        $cage = Cage::create([
            'cage_asset_id' => $asset->id, 'inbound_id' => $order->id, 'product_id' => $this->product->id, 'customer_id' => $this->customer->id,
            'jumlah_dus_awal' => 10, 'jumlah_dus_sisa' => 10, 'pallet_type_id' => $pallet->id, 'gross_kg' => 120, 'tare_kg' => 20, 'net_kg' => 100,
            'lot_no' => 'L', 'status' => CageStatus::STORED, 'stock_status' => 'Normal', 'tgl_masuk' => $masuk,
        ]);
        StockMovement::create(['cage_id' => $cage->id, 'tipe' => 'IN', 'dus' => 10, 'net_kg' => 100, 'tanggal' => $masuk]);

        return $cage;
    }

    private function generate(string $asOf): array
    {
        $service = app(InvoiceGenerationService::class);

        return [$service->generateForCustomer($this->customer, Carbon::parse($asOf), strict: false), $service];
    }

    public function test_tanggal_terbit_is_last_day_of_month_dynamically(): void
    {
        foreach (['2026-02-10' => '2026-02-28', '2028-02-10' => '2028-02-29', '2026-04-15' => '2026-04-30', '2026-08-01' => '2026-08-31', '2026-12-31' => '2026-12-31'] as $asOf => $akhir) {
            $this->assertSame($akhir, Invoice::tanggalTerbitFor(Invoice::billingMonthFor(Carbon::parse($asOf)))->toDateString(), $asOf);
        }
    }

    public function test_generated_invoice_has_month_reference_and_terbit_date_and_jatuh_tempo(): void
    {
        $this->cage('2026-09-05');

        [$invoices] = $this->generate('2026-09-15');
        $invoice = $invoices->first();

        $this->assertSame('2026-09-01', $invoice->billing_month->toDateString());
        $this->assertSame('BNS-202609', $invoice->billing_reference);
        $this->assertSame('2026-09-30', $invoice->tanggal->toDateString());
        $this->assertSame('2026-09-30', $invoice->jatuh_tempo->toDateString());
        $this->assertSame('Tagihan Bulanan', $invoice->metode);
    }

    public function test_february_leap_and_regular_years(): void
    {
        $this->cage('2027-01-05');
        [$reg] = $this->generate('2027-02-10');
        $this->assertSame('2027-02-28', $reg->first()->tanggal->toDateString());
        $this->assertSame('BNS-202702', $reg->first()->billing_reference);

        Invoice::query()->delete();
        DB::table('cages')->update(['tgl_tertagih_sampai' => null]);
        DB::table('invoice_lines')->delete();
    }

    public function test_database_unique_prevents_two_invoices_for_same_customer_and_month(): void
    {
        $base = ['customer_id' => $this->customer->id, 'metode' => 'x', 'periode_awal' => now(), 'periode_akhir' => now(), 'subtotal' => 0, 'diskon' => 0, 'ppn' => 0, 'total' => 0, 'status' => 'draft', 'ppn_auto' => false, 'billing_month' => '2026-09-01'];
        Invoice::create($base);

        $this->expectException(QueryException::class);
        Invoice::create($base);
    }

    public function test_legacy_invoices_with_null_month_never_collide_and_stay_readable(): void
    {
        $base = ['customer_id' => $this->customer->id, 'metode' => 'lama', 'periode_awal' => now(), 'periode_akhir' => now(), 'subtotal' => 0, 'diskon' => 0, 'ppn' => 0, 'total' => 0, 'status' => 'terbit', 'ppn_auto' => false];
        $a = Invoice::create($base);
        $b = Invoice::create($base);

        $this->assertNull($a->billing_month);
        $this->assertSame($a->created_at->toDateString(), $a->tanggalTerbit()->toDateString(), 'tanggal lama = tanggal dibuat');
        $this->assertNotSame($a->id, $b->id);
    }

    public function test_one_run_makes_one_invoice_with_storage_and_transaction_lines(): void
    {
        $this->cage('2026-09-05');

        [$invoices] = $this->generate('2026-09-15');

        $this->assertCount(1, $invoices, 'sewa bulanan + biaya transaksi dalam SATU invoice');
        $jenis = $invoices->first()->lines->pluck('jenis_baris')->unique()->sort()->values()->all();
        $this->assertContains('inbound', $jenis);
        $this->assertTrue(collect($jenis)->contains(fn ($j) => str_starts_with($j, 'sewa_')));
    }

    public function test_second_run_same_month_appends_new_lines_to_the_draft_invoice(): void
    {
        $this->cage('2026-09-05');
        [$pertama] = $this->generate('2026-09-15');
        $jumlahAwal = $pertama->first()->lines()->count();

        $this->cage('2026-09-20'); // cage baru masuk 20 Sep
        [$kedua, $service] = $this->generate('2026-09-30');

        $this->assertCount(1, $kedua);
        $this->assertTrue($service->appendedToExisting);
        $this->assertSame($pertama->first()->id, $kedua->first()->id);
        $this->assertSame(1, Invoice::count());
        $this->assertGreaterThan($jumlahAwal, $kedua->first()->lines()->count());
        $this->assertSame('2026-09-30', $kedua->first()->tanggal->toDateString(), 'header tidak berubah');
    }

    public function test_run_with_nothing_new_creates_nothing_and_leaves_the_draft_untouched(): void
    {
        $this->cage('2026-09-05');
        [$pertama] = $this->generate('2026-09-15');
        $baris = $pertama->first()->lines()->count();

        [$kedua] = $this->generate('2026-09-15');

        $this->assertCount(0, $kedua);
        $this->assertSame(1, Invoice::count());
        $this->assertSame($baris, $pertama->first()->lines()->count());
    }

    public function test_terbit_or_lunas_invoice_is_never_changed_and_generation_is_refused_with_warning(): void
    {
        $this->cage('2026-09-05');
        [$pertama] = $this->generate('2026-09-15');
        $invoice = $pertama->first();
        $baris = $invoice->lines()->count();

        foreach (['terbit', 'lunas'] as $status) {
            $invoice->update(['status' => $status]);
            $this->cage('2026-09-22');

            [$hasil, $service] = $this->generate('2026-09-30');

            $this->assertCount(0, $hasil);
            $this->assertSame($baris, $invoice->fresh()->lines()->count(), 'R10: tidak diubah');
            $this->assertStringContainsString($invoice->no, implode(' ', $service->warnings));
            $this->assertSame(1, Invoice::count());
        }
    }

    public function test_different_months_make_different_invoices(): void
    {
        $this->cage('2026-08-05');
        [$agustus] = $this->generate('2026-08-31');
        [$september] = $this->generate('2026-09-30');

        $this->assertSame(2, Invoice::count());
        $this->assertSame(['BNS-202608', 'BNS-202609'], [$agustus->first()->billing_reference, $september->first()->billing_reference]);
    }

    public function test_efaktur_and_revenue_use_tanggal_terbit_with_created_at_fallback(): void
    {
        $this->cage('2026-09-05');
        [$invoices] = $this->generate('2026-09-15');
        $invoice = $invoices->first();
        $invoice->update(['status' => 'terbit']);

        $export = Export::create(['file_disk' => 'local', 'file_name' => 't.xlsx', 'exporter' => EFakturInvoiceExporter::class, 'total_rows' => 1, 'user_id' => auth()->id()]);
        $map = ['customer.npwp' => 'NPWP', 'dpp' => 'DPP', 'ppn' => 'PPN', 'no' => 'No. Invoice', 'tanggal' => 'Tanggal'];
        $row = (new EFakturInvoiceExporter($export, $map, []))($invoice);

        $this->assertSame('30/09/2026', $row[4], 'tanggal terbit (akhir bulan tagihan), bukan tanggal generate');

        $this->assertSame('30 September 2026', $invoice->tanggalTerbit()->locale('id')->translatedFormat('d F Y'));
    }

    public function test_pdf_shows_tanggal_terbit_and_reference(): void
    {
        $this->cage('2026-09-05');
        $invoice = $this->generate('2026-09-15')[0]->first();

        $html = view('pdf.invoice', ['invoice' => $invoice->load(['customer', 'lines']), 'lembar' => [1 => 'Asli']])->render();

        $this->assertStringContainsString('BNS-202609', $html);
        $this->assertStringContainsString('30 September 2026', $html);
    }

    public function test_revenue_chart_groups_by_tanggal_terbit_not_created_at(): void
    {
        // dibuat 5 Okt (created_at), tetapi tanggal terbit 30 Sep -> masuk bucket SEPTEMBER, bukan Oktober
        Carbon::setTestNow('2026-10-05');
        $this->cage('2026-09-05');
        $invoice = $this->generate('2026-09-15')[0]->first();
        // Historical reporting fixture; normal Draft writes now enforce calculated totals.
        \Illuminate\Support\Facades\DB::table('invoices')->where('id', $invoice->id)->update(['total' => 1000]);

        $totals = Livewire::test(RevenueChartWidget::class, ['filters' => ['period' => '1y']])->instance()->computeTotals();

        $this->assertSame(1000.0, (float) $totals[count($totals) - 2], 'bucket September');
        $this->assertSame(0.0, (float) $totals[count($totals) - 1], 'bucket Oktober (created_at) kosong');
        Carbon::setTestNow();
    }

    public function test_new_invoice_snapshots_terms_contact_and_tax_without_changing_old_invoice(): void
    {
        \App\Models\Setting::current()->update(['default_payment_terms_days' => 14, 'pph23_rate' => 2, 'coretax_code' => '04']);
        $this->customer->update(['billing_email' => 'billing@example.test', 'withholds_pph23' => true]);
        $this->cage('2026-09-05');
        [$invoices] = $this->generate('2026-09-30');
        $invoice = $invoices->first();
        $this->assertSame('2026-10-14', $invoice->jatuh_tempo->toDateString());
        $this->assertSame(14, $invoice->payment_terms_days);
        $this->assertSame('billing@example.test', $invoice->billing_email);
        $this->assertSame('04', $invoice->coretax_code);
        $invoice->update(['diskon' => 1000]);
        $invoice->recalculateTotals();
        $this->assertEquals(round(((float) $invoice->subtotal - 1000) * .02), $invoice->pph23Information());
        $this->assertEquals(round((float) $invoice->subtotal - 1000 + (float) $invoice->ppn), $invoice->total);
        $header = $invoice->fresh()->getAttributes();
        $this->customer->update(['billing_email' => 'new@example.test', 'payment_terms_days' => 0, 'withholds_pph23' => false]);
        \App\Models\Setting::current()->update(['pph23_rate' => 3, 'coretax_code' => '01', 'default_payment_terms_days' => 30]);
        $this->generate('2026-09-30');
        $this->assertSame($header, $invoice->fresh()->getAttributes());
        [$next] = $this->generate('2026-10-31');
        $next = $next->first();
        $this->assertSame('2026-10-31', $next->jatuh_tempo->toDateString());
        $this->assertSame(0, $next->payment_terms_days);
        $this->assertSame('new@example.test', $next->billing_email);
        $this->assertNull($next->pph23Information());
        $html = view('pdf.partials.invoice-body', ['invoice' => $invoice->fresh()])->render();
        $this->assertStringContainsString('Informasi PPh 23', $html);
        $this->assertStringContainsString('billing@example.test', $html);
        $this->assertStringContainsString('14/10/2026', $html);
    }

}
