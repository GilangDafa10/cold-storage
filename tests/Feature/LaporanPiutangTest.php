<?php

namespace Tests\Feature;

use App\Filament\Exports\InvoiceExporter;
use App\Filament\Pages\LaporanPiutang;
use App\Models\Customer;
use App\Models\Invoice;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Review 2 O7 (2026-09-07): "laporan piutang sederhana (invoice belum
 * lunas per customer)" (prd.md §9.2) -- sebelum ini cuma widget kecil di
 * Home. Halaman baru, tab ke-7 grup "Laporan" (lihat Y13).
 */
class LaporanPiutangTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->actingAs(User::factory()->create());
    }

    protected function makeInvoice(array $overrides = []): Invoice
    {
        $customer = $overrides['customer'] ?? Customer::create(['kode' => 'C'.rand(1000, 9999), 'nama' => 'PT Uji '.(Customer::count() + 1)]);
        unset($overrides['customer']);

        $defaults = [
            'customer_id' => $customer->id,
            'no' => 'INV-TEST-'.rand(100000, 999999),
            'metode' => 'per_palet_periode',
            'status' => 'terbit',
            'periode_awal' => now()->subDays(30),
            'periode_akhir' => now()->subDays(10),
            'subtotal' => 500000,
            'ppn' => 0,
            'total' => 500000,
        ];

        return Invoice::create(array_merge($defaults, $overrides));
    }

    public function test_only_terbit_invoices_appear_not_draft_or_lunas(): void
    {
        $terbit = $this->makeInvoice(['status' => 'terbit']);
        $draft = $this->makeInvoice(['status' => 'draft']);
        $lunas = $this->makeInvoice(['status' => 'lunas']);

        Livewire::test(LaporanPiutang::class)
            ->assertCanSeeTableRecords([$terbit])
            ->assertCanNotSeeTableRecords([$draft, $lunas]);
    }

    /**
     * jatuh_tempo TIDAK di-set di sini secara sengaja -- invoice "gaya
     * lama" (dibuat sebelum Review 3 P2 menambahkan kolom ini) harus
     * fallback ke periode_akhir, bukan error/null. Lihat
     * Invoice::umurPiutangHari().
     */
    public function test_umur_piutang_falls_back_to_periode_akhir_when_jatuh_tempo_is_null(): void
    {
        $invoice = $this->makeInvoice(['periode_akhir' => now()->subDays(45)]);

        Livewire::test(LaporanPiutang::class)
            ->assertTableColumnStateSet('umur_hari', 45, $invoice);
    }

    public function test_umur_piutang_uses_jatuh_tempo_when_set_not_periode_akhir(): void
    {
        // periode_akhir 45 hari lalu, TAPI jatuh_tempo baru 10 hari lalu
        // (mis. termin pembayaran 35 hari) -- umur piutang harus ikut
        // jatuh_tempo, bukan periode_akhir.
        $invoice = $this->makeInvoice([
            'periode_akhir' => now()->subDays(45),
            'jatuh_tempo' => now()->subDays(10),
        ]);

        Livewire::test(LaporanPiutang::class)
            ->assertTableColumnStateSet('umur_hari', 10, $invoice);
    }

    /**
     * Review 3 P2 (2026-09-08): reviewer eksternal ketemu invoice dengan
     * periode_akhir di MASA DEPAN (digenerate pakai tanggal acuan yang
     * dimajukan) tampil Umur Piutang = -22 -- laporan piutang dengan
     * angka minus langsung dipertanyakan pemilik. Sekarang HARUS tampil
     * "Belum jatuh tempo", bukan angka negatif berapa pun.
     */
    public function test_umur_piutang_shows_belum_jatuh_tempo_not_negative_number_when_due_date_is_future(): void
    {
        $invoice = $this->makeInvoice([
            'periode_akhir' => now()->addDays(22),
            'jatuh_tempo' => now()->addDays(22),
        ]);

        Livewire::test(LaporanPiutang::class)
            ->assertTableColumnFormattedStateSet('umur_hari', 'Belum jatuh tempo', $invoice);
    }

    public function test_oldest_jatuh_tempo_sorted_first_by_default(): void
    {
        $old = $this->makeInvoice(['jatuh_tempo' => now()->subDays(90)]);
        $new = $this->makeInvoice(['jatuh_tempo' => now()->subDays(5)]);

        Livewire::test(LaporanPiutang::class)
            ->assertCanSeeTableRecords([$old, $new], inOrder: true);
    }

    public function test_customer_filter_narrows_results(): void
    {
        $customerA = Customer::create(['kode' => 'CA', 'nama' => 'Customer A']);
        $customerB = Customer::create(['kode' => 'CB', 'nama' => 'Customer B']);

        $invoiceA = $this->makeInvoice(['customer' => $customerA]);
        $invoiceB = $this->makeInvoice(['customer' => $customerB]);

        Livewire::test(LaporanPiutang::class)
            ->filterTable('customer_id', $customerA->id)
            ->assertCanSeeTableRecords([$invoiceA])
            ->assertCanNotSeeTableRecords([$invoiceB]);
    }

    public function test_export_pdf_action_returns_valid_pdf(): void
    {
        $this->makeInvoice();

        Livewire::test(LaporanPiutang::class)
            ->callTableAction('exportPdf')
            ->assertSuccessful();
    }

    public function test_export_excel_action_runs_without_error(): void
    {
        $this->makeInvoice();

        Livewire::test(LaporanPiutang::class)
            ->callTableAction('export')
            ->assertHasNoTableActionErrors();
    }

    // ---- Billing C9: invoice bulanan (referensi tagihan & tanggal terbit)

    public function test_monthly_invoice_shows_reference_and_terbit_date_and_legacy_invoice_falls_back(): void
    {
        $bulanan = $this->makeInvoice(['billing_month' => '2026-09-01', 'billing_reference' => 'BNS-202609', 'tanggal' => '2026-09-30']);
        $lama = $this->makeInvoice(['total' => 0]);

        Livewire::test(LaporanPiutang::class)
            ->assertTableColumnStateSet('billing_reference', 'BNS-202609', $bulanan)
            ->assertTableColumnFormattedStateSet('tanggal', $bulanan->tanggalTerbit()->translatedFormat('d M Y'), $bulanan)
            ->assertTableColumnFormattedStateSet('tanggal', $lama->created_at->translatedFormat('d M Y'), $lama)
            ->assertTableColumnFormattedStateSet('total', 'Rp 0', $lama)
            ->assertSee('Referensi Tagihan')
            ->assertSee('Tanggal Terbit');
    }

    public function test_exporter_has_reference_and_terbit_date_columns_appended_at_the_end(): void
    {
        $kolom = collect(InvoiceExporter::getColumns())->map(fn ($c) => $c->getLabel())->all();

        $this->assertSame(['No. Invoice', 'Pelanggan', 'Periode Awal', 'Periode Akhir', 'Total (Rp)', 'Umur Piutang (Hari)', 'Referensi Tagihan', 'Tanggal Terbit'], $kolom);
    }

    public function test_pdf_shows_reference_and_terbit_date(): void
    {
        $invoice = $this->makeInvoice(['billing_reference' => 'BNS-202609', 'tanggal' => '2026-09-30']);

        $html = view('pdf.laporan-piutang', ['rows' => collect([$invoice->load('customer')])])->render();

        $this->assertStringContainsString('BNS-202609', $html);
        $this->assertStringContainsString('30/09/2026', $html);
    }
}
