<?php

namespace Tests\Feature;

use App\Filament\Exports\EFakturInvoiceExporter;
use App\Filament\Resources\InvoiceResource\Pages\ListInvoices;
use App\Models\Customer;
use App\Models\Invoice;
use App\Models\User;
use Filament\Actions\Exports\Models\Export;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Revisi lanjutan #16 (2026-09-23, disetujui user): export invoice untuk
 * kebutuhan upload e-Faktur -- kolom NPWP/DPP/PPN/No. Invoice/Tanggal.
 * Lihat komentar lengkap di App\Filament\Exports\EFakturInvoiceExporter.
 */
class EFakturInvoiceExporterTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->actingAs(User::factory()->create());
    }

    protected function makeInvoice(array $overrides = []): Invoice
    {
        $customer = $overrides['customer'] ?? Customer::create(['kode' => 'C'.rand(1000, 9999), 'nama' => 'PT Uji '.Str::uuid(), 'npwp' => '01.234.567.8-901.000']);
        unset($overrides['customer']);

        $defaults = [
            'customer_id' => $customer->id,
            'no' => 'INV-TEST-'.rand(100000, 999999),
            'metode' => 'per_palet_periode',
            'status' => 'terbit',
            'periode_awal' => now()->subDays(30),
            'periode_akhir' => now()->subDays(10),
            'subtotal' => 1000000,
            'diskon' => 0,
            'ppn' => 110000,
            'total' => 1110000,
        ];

        return Invoice::create(array_merge($defaults, $overrides));
    }

    /**
     * Invoke Exporter::__invoke() langsung (pola sama CageAssetImporterTest/
     * LocationImporterTest untuk Importer) -- dapat baris array persis
     * yang akan ditulis ke Excel, tanpa perlu parse file .xlsx sungguhan.
     */
    protected function exportRow(Invoice $invoice): array
    {
        $export = Export::create([
            'file_disk' => 'local',
            'file_name' => 'test.xlsx',
            'exporter' => EFakturInvoiceExporter::class,
            'total_rows' => 1,
            'user_id' => auth()->id(),
        ]);

        $columnMap = ['customer.npwp' => 'NPWP', 'dpp' => 'DPP', 'ppn' => 'PPN', 'no' => 'No. Invoice', 'tanggal' => 'Tanggal'];
        $exporter = new EFakturInvoiceExporter($export, $columnMap, []);

        return $exporter($invoice);
    }

    public function test_dpp_is_subtotal_minus_diskon_not_raw_subtotal(): void
    {
        $invoice = $this->makeInvoice(['subtotal' => 1000000, 'diskon' => 150000, 'ppn' => 93500]);

        [$npwp, $dpp, $ppn, $no, $tanggal] = $this->exportRow($invoice);

        $this->assertSame('01.234.567.8-901.000', $npwp);
        $this->assertEquals(850000.0, $dpp, 'DPP harus subtotal - diskon (1.000.000 - 150.000), bukan subtotal mentah');
        $this->assertEquals(93500.0, $ppn);
        $this->assertSame($invoice->no, $no);
        $this->assertSame($invoice->created_at->format('d/m/Y'), $tanggal, 'invoice lama (tanpa tanggal terbit) jatuh kembali ke tanggal dibuat');
    }

    public function test_dpp_equals_subtotal_when_no_diskon(): void
    {
        $invoice = $this->makeInvoice(['subtotal' => 500000, 'diskon' => 0]);

        [, $dpp] = $this->exportRow($invoice);

        $this->assertEquals(500000.0, $dpp);
    }

    public function test_export_action_excludes_draft_invoices(): void
    {
        config(['queue.default' => 'database']);

        $terbit = $this->makeInvoice(['status' => 'terbit']);
        $lunas = $this->makeInvoice(['status' => 'lunas']);
        $draft = $this->makeInvoice(['status' => 'draft']);

        Livewire::test(ListInvoices::class)
            ->callAction('exportEFaktur')
            ->assertHasNoActionErrors();

        $export = $this->runQueueUntilExportCompletes();

        $this->assertNotNull($export?->completed_at);
        $this->assertSame(2, $export->total_rows, 'terbit + lunas = 2, draft harus dikecualikan tanpa syarat (bukan cuma lewat filter opsional)');
        $this->assertDatabaseHas('notifications', ['notifiable_id' => auth()->id()]);
    }

    public function test_export_action_runs_without_error_when_customer_has_no_npwp(): void
    {
        config(['queue.default' => 'database']);

        $customer = Customer::create(['kode' => 'NONPWP', 'nama' => 'PT Tanpa NPWP']);
        $this->makeInvoice(['customer' => $customer]);

        Livewire::test(ListInvoices::class)
            ->callAction('exportEFaktur')
            ->assertHasNoActionErrors();

        $export = $this->runQueueUntilExportCompletes();

        $this->assertNotNull($export?->completed_at);
        $this->assertSame(1, $export->successful_rows);
        $this->assertDatabaseHas('notifications', ['notifiable_id' => auth()->id()]);
    }

    public function test_optional_coretax_column_retains_invoice_snapshot_and_legacy_blank(): void
    {
        $invoice = $this->makeInvoice(['coretax_code' => '04']);
        $export = Export::create(['file_disk' => 'local', 'file_name' => 'test.xlsx',
            'exporter' => EFakturInvoiceExporter::class, 'total_rows' => 1, 'user_id' => auth()->id()]);
        $exporter = new EFakturInvoiceExporter($export, ['coretax_code' => 'Kode Transaksi Coretax'], []);
        $this->assertSame(['04'], $exporter($invoice));
        \App\Models\Setting::current()->update(['coretax_code' => '01']);
        $this->assertSame(['04'], $exporter($invoice->fresh()));
        $this->assertSame([null], $exporter($this->makeInvoice()));
    }

}
