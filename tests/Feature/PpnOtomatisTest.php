<?php

namespace Tests\Feature;

use App\Filament\Pages\Pengaturan;
use App\Filament\Resources\InvoiceResource\Pages\EditInvoice;
use App\Models\Customer;
use App\Models\Invoice;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Revisi P2-3 (spek 9.9): PPN = tarif x (faktor DPP x (subtotal - diskon)),
 * default 12% x 11/12 (efektif 11%), dibulatkan rupiah penuh, snapshot
 * tarif per invoice.
 */
class PpnOtomatisTest extends TestCase
{
    use RefreshDatabase;

    protected function makeInvoice(float $lineAmount, array $attrs = []): Invoice
    {
        $customer = Customer::create(['kode' => 'C'.rand(1000, 9999), 'nama' => 'PT Uji '.Str::uuid(), 'npwp' => '01.234.567.8-901.000']);
        $invoice = Invoice::create(array_merge([
            'customer_id' => $customer->id, 'metode' => 'Sewa Bulanan', 'status' => 'draft',
            'periode_awal' => now(), 'periode_akhir' => now(),
        ], (new Invoice)->snapshotPpnFromSetting(), $attrs));
        $invoice->lines()->create(['deskripsi' => 'x', 'qty' => 1, 'satuan' => 'kali', 'tarif' => $lineAmount, 'jumlah' => $lineAmount]);
        $invoice->recalculateTotals();

        return $invoice->fresh();
    }

    public function test_default_is_12_percent_of_11_12_dpp_effectively_11_percent(): void
    {
        $inv = $this->makeInvoice(1000000);

        $this->assertEquals(916667, $inv->dpp);
        $this->assertEquals(110000, $inv->ppn);
        $this->assertEquals(1110000, $inv->total);
    }

    public function test_diskon_is_subtracted_before_dpp(): void
    {
        $inv = $this->makeInvoice(1000000, ['diskon' => 100000]);

        $this->assertEquals(825000, $inv->dpp); // 900000 x 11/12
        $this->assertEquals(99000, $inv->ppn);
        $this->assertEquals(999000, $inv->total);
    }

    public function test_rounds_to_whole_rupiah_even_when_subtotal_has_cents(): void
    {
        $inv = $this->makeInvoice(718333.33);

        $this->assertEquals(658472, $inv->dpp);
        $this->assertEquals(79017, $inv->ppn);
        $this->assertEquals(797350, $inv->total);
    }

    public function test_zero_rate_gives_zero_ppn_without_error(): void
    {
        Setting::current()->update(['ppn_rate' => 0]);
        $inv = $this->makeInvoice(500000);

        $this->assertEquals(0, $inv->ppn);
        $this->assertEquals(500000, $inv->total);
    }

    public function test_changing_setting_affects_new_invoices_only(): void
    {
        $old = $this->makeInvoice(1000000);

        Setting::current()->update(['ppn_rate' => 10, 'dpp_numerator' => 1, 'dpp_denominator' => 1]);
        $new = $this->makeInvoice(1000000);

        $this->assertEquals(100000, $new->ppn);
        $this->assertEquals(1000000, $new->dpp);

        // Invoice lama dihitung ulang (baris berubah) tetap pakai snapshot-nya sendiri.
        $old->lines()->create(['deskripsi' => 'y', 'qty' => 1, 'satuan' => 'kali', 'tarif' => 1000000, 'jumlah' => 1000000]);
        $old->recalculateTotals();
        $this->assertEquals(220000, $old->fresh()->ppn);
    }

    public function test_legacy_manual_invoice_is_not_touched(): void
    {
        $customer = Customer::create(['kode' => 'CL', 'nama' => 'Lama']);
        $inv = Invoice::create(['customer_id' => $customer->id, 'metode' => 'x', 'status' => 'terbit', 'ppn' => 55000, 'periode_awal' => now(), 'periode_akhir' => now()]);
        $inv->lines()->create(['deskripsi' => 'x', 'qty' => 1, 'satuan' => 'kali', 'tarif' => 500000, 'jumlah' => 500000]);
        $inv->recalculateTotals();

        $this->assertFalse($inv->fresh()->ppn_auto);
        $this->assertEquals(55000, $inv->fresh()->ppn);
        $this->assertEquals(555000, $inv->fresh()->total);
    }

    public function test_setting_can_be_changed_from_pengaturan_page(): void
    {
        $this->actingAs(User::factory()->supervisor()->create());

        Livewire::test(Pengaturan::class)
            ->fillForm(['ppn_rate' => 11, 'dpp_numerator' => 1, 'dpp_denominator' => 1])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertEquals(11, Setting::current()->ppn_rate);
    }

    public function test_tax_is_readonly_and_manual_toggle_removed_on_draft_and_issued(): void
    {
        $this->actingAs(User::factory()->supervisor()->create());
        foreach (['draft', 'terbit'] as $status) {
            $inv = $this->makeInvoice(1000000, ['status' => $status]);
            Livewire::test(EditInvoice::class, ['record' => $inv->getRouteKey()])
                ->assertFormFieldDoesNotExist('ppn_auto')->assertFormFieldIsDisabled('ppn')
                ->fillForm(['ppn' => 50000])->call('save')->assertHasNoFormErrors();
            $this->assertTrue($inv->fresh()->ppn_auto);
            $this->assertEquals(110000, $inv->fresh()->ppn);
        }
    }

    public function test_draft_cannot_override_tax_or_snapshot_with_manual_amount(): void
    {
        $invoice = $this->makeInvoice(1830000, ['diskon' => 10000]);
        $invoice->update(['ppn_auto' => false, 'ppn' => 50000, 'ppn_rate' => 1, 'dpp_numerator' => 1, 'dpp_denominator' => 1]);
        $invoice->refresh();
        $this->assertTrue($invoice->ppn_auto);
        $this->assertEquals(12, $invoice->ppn_rate);
        $this->assertEquals(1668333, $invoice->dpp);
        $this->assertEquals(200200, $invoice->ppn);
        $this->assertEquals(2020200, $invoice->total);
    }

    public function test_issued_manual_invoice_requires_reason_and_supervisor_reopen_records_correction(): void
    {
        $this->actingAs(User::factory()->supervisor()->create());
        $invoice = $this->makeInvoice(1830000, ['status' => 'terbit', 'diskon' => 10000, 'ppn_auto' => false, 'ppn' => 50000]);
        $before = $invoice->getAttributes();
        Livewire::test(EditInvoice::class, ['record' => $invoice->id])
            ->fillForm(['status' => 'draft'])->call('save')->assertHasFormErrors(['correction_reason']);
        $this->assertSame($before, $invoice->fresh()->getAttributes());
        Livewire::test(EditInvoice::class, ['record' => $invoice->id])
            ->fillForm(['status' => 'draft', 'correction_reason' => 'Koreksi PPN manual dari feedback handover'])
            ->call('save')->assertHasNoFormErrors();
        $this->assertSame('draft', $invoice->fresh()->status);
        $this->assertEquals(200200, $invoice->fresh()->ppn);
        $log = \App\Models\ActivityLog::where('aksi', 'invoicing.ubah_status')->where('record_id', $invoice->id)->latest('id')->firstOrFail();
        $this->assertSame('Koreksi PPN manual dari feedback handover', $log->metadata['reason']);
        $this->assertEquals(50000, $log->metadata['before']['ppn']);
        $this->assertEquals(200200, $log->metadata['after']['ppn']);
        $this->assertSame('terbit', $log->metadata['before']['status']);
        $this->assertSame('draft', $log->metadata['after']['status']);
        $details = implode(' ', \App\Support\ActivityLogDisplay::details($log));
        $this->assertStringContainsString('PPN: 50000.00 → 200200.00', $details);
        $this->assertStringContainsString('Alasan: Koreksi PPN manual', $details);
    }

    public function test_legacy_manual_draft_cannot_be_issued_without_automatic_recalculation(): void
    {
        $invoice = $this->makeInvoice(1830000, ['diskon' => 10000]);
        // Existing historical data can predate the current write guard.
        \Illuminate\Support\Facades\DB::table('invoices')->where('id', $invoice->id)->update(['ppn_auto' => false, 'ppn' => 50000, 'dpp' => null, 'total' => 1870000]);
        $reasons = app(\App\Services\MonthlyInvoiceService::class)->issuanceReasons($invoice->fresh());
        $this->assertStringContainsString('PPN wajib dihitung otomatis', implode(' ', $reasons));
    }

    public function test_paid_manual_invoice_quick_reopen_requires_reason_and_records_original_amount(): void
    {
        $this->actingAs(User::factory()->supervisor()->create());
        $invoice = $this->makeInvoice(1830000, ['status' => 'lunas', 'diskon' => 10000, 'ppn_auto' => false, 'ppn' => 50000]);
        $before = $invoice->getAttributes();
        $page = Livewire::test(\App\Filament\Resources\InvoiceResource\Pages\ListInvoices::class);
        $page->callTableAction('edit', $invoice, data: ['status' => 'draft'])->assertHasTableActionErrors(['correction_reason']);
        $this->assertSame($before, $invoice->fresh()->getAttributes());
        $page->unmountTableAction()->callTableAction('edit', $invoice, data: ['status' => 'draft', 'correction_reason' => 'Koreksi nominal dan tinjau pembayaran lama'])
            ->assertHasNoTableActionErrors();
        $this->assertSame('draft', $invoice->fresh()->status);
        $this->assertEquals(200200, $invoice->fresh()->ppn);
        $log = \App\Models\ActivityLog::where('aksi', 'invoicing.ubah_status')->where('record_id', $invoice->id)->latest('id')->firstOrFail();
        $this->assertSame('lunas', $log->metadata['before']['status']);
        $this->assertEquals(50000, $log->metadata['before']['ppn']);
        $this->assertEquals(200200, $log->metadata['after']['ppn']);
    }

    public function test_editing_due_date_keeps_issued_and_paid_manual_tax_historical(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        foreach (['terbit', 'lunas'] as $status) {
            $invoice = $this->makeInvoice(1830000, ['status' => $status, 'diskon' => 10000, 'ppn_auto' => false, 'ppn' => 50000]);
            Livewire::test(\App\Filament\Resources\InvoiceResource\Pages\ListInvoices::class)
                ->callTableAction('edit', $invoice, data: ['jatuh_tempo' => '2026-12-31', 'ppn_auto' => true, 'ppn' => 200200])
                ->assertHasNoTableActionErrors();
            $this->assertSame($status, $invoice->fresh()->status);
            $this->assertFalse($invoice->fresh()->ppn_auto);
            $this->assertEquals(50000, $invoice->fresh()->ppn);
            $this->assertEquals(1870000, $invoice->fresh()->total);
        }
    }

    public function test_pdf_shows_dpp_nilai_lain_and_both_npwp(): void
    {
        Setting::current()->update(['company_npwp' => '99.999.999.9-999.999']);
        $inv = $this->makeInvoice(1000000);

        $html = view('pdf.invoice', ['invoice' => $inv->load('customer', 'lines')])->render();

        $this->assertStringContainsString('DPP Nilai Lain', $html);
        $this->assertStringContainsString('Rp 916.667', $html);
        $this->assertStringContainsString('PPN 12%', $html);
        $this->assertStringContainsString('01.234.567.8-901.000', $html);
        $this->assertStringContainsString('99.999.999.9-999.999', $html);
    }

    public function test_efaktur_export_uses_dpp_nilai_lain_for_auto_and_subtotal_minus_diskon_for_legacy(): void
    {
        $auto = $this->makeInvoice(1000000);
        $this->assertEquals(916667.0, $auto->dppUntukPajak());

        $legacy = Invoice::create(['customer_id' => $auto->customer_id, 'metode' => 'x', 'status' => 'terbit', 'subtotal' => 500000, 'diskon' => 50000, 'periode_awal' => now(), 'periode_akhir' => now()]);
        $this->assertEquals(450000.0, $legacy->dppUntukPajak());
    }
}
