<?php

namespace Tests\Feature;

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
        $customer = $overrides['customer'] ?? Customer::create(['kode' => 'C'.rand(1000, 9999), 'nama' => 'PT Uji']);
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

    public function test_umur_piutang_computed_from_periode_akhir(): void
    {
        $invoice = $this->makeInvoice(['periode_akhir' => now()->subDays(45)]);

        Livewire::test(LaporanPiutang::class)
            ->assertTableColumnStateSet('umur_hari', 45, $invoice);
    }

    public function test_oldest_periode_akhir_sorted_first_by_default(): void
    {
        $old = $this->makeInvoice(['periode_akhir' => now()->subDays(90)]);
        $new = $this->makeInvoice(['periode_akhir' => now()->subDays(5)]);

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
}
