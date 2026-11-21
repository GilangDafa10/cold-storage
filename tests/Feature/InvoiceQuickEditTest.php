<?php

namespace Tests\Feature;

use App\Filament\Pages\LaporanJatuhTempoPeriode;
use App\Filament\Resources\InvoiceResource\Pages\ListInvoices;
use App\Filament\Support\InvoiceQuickEdit;
use App\Models\Customer;
use App\Models\Invoice;
use App\Models\InvoiceLine;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class InvoiceQuickEditTest extends TestCase
{
    use RefreshDatabase;

    private function invoice(string $status = 'draft'): Invoice
    {
        $customer = Customer::create(['kode' => 'POPUP', 'nama' => 'PT Popup Tagihan']);
        $invoice = Invoice::create(['customer_id' => $customer->id, 'periode_awal' => '2026-09-01', 'periode_akhir' => '2026-09-30', 'billing_month' => '2026-09-01',
            'status' => $status, 'metode' => 'Sewa', 'ppn_auto' => true, 'ppn_rate' => 12, 'dpp_numerator' => 11, 'dpp_denominator' => 12]);
        InvoiceLine::create(['invoice_id' => $invoice->id, 'deskripsi' => 'Penyimpanan', 'qty' => 1, 'satuan' => 'palet', 'tarif' => 100000, 'jumlah' => 100000]);
        $invoice->recalculateTotals();
        return $invoice->fresh();
    }

    public function test_centered_modal_stages_discount_and_tax_and_cancel_preserves_invoice(): void
    {
        $this->actingAs(User::factory()->supervisor()->create());
        $invoice = $this->invoice(); $before = $invoice->getAttributes();
        $page = Livewire::test(ListInvoices::class)->mountTableAction('edit', $invoice)
            ->assertTableActionMounted('edit')->assertSee('Ubah invoice')->assertSee('PT Popup Tagihan');
        $action = $page->instance()->getMountedTableAction();
        $this->assertNull($action->getUrl()); $this->assertFalse($action->isModalSlideOver());
        $page->setTableActionData(['diskon' => 10000, 'ppn_auto' => false, 'ppn' => 5000])->assertSee('95.000');
        $this->assertSame($before, $invoice->fresh()->getAttributes());
        $page->unmountTableAction()->assertSet('mountedTableActions', []);
        $this->assertSame($before, $invoice->fresh()->getAttributes());
    }

    public function test_save_applies_discount_and_manual_tax_only_when_confirmed_and_keeps_transaction_dates(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $invoice = $this->invoice();
        Livewire::test(ListInvoices::class)->callTableAction('edit', $invoice, data: ['diskon' => 10000, 'ppn_auto' => false, 'ppn' => 5000, 'jatuh_tempo' => '2026-11-30'])
            ->assertHasNoTableActionErrors()->assertSet('mountedTableActions', [])->assertNoRedirect();
        $invoice->refresh();
        $this->assertEquals(95000, $invoice->total);$this->assertEquals(5000, $invoice->ppn);
        $this->assertSame('draft', $invoice->status);$this->assertFalse($invoice->ppn_auto);
        $this->assertSame('2026-11-30', $invoice->jatuh_tempo->toDateString());
        $this->assertSame('2026-09-01', $invoice->periode_awal->toDateString());
        $this->assertSame('2026-09-30', $invoice->periode_akhir->toDateString());
    }

    public function test_automatic_preview_matches_saved_snapshot_and_status_summary_refreshes(): void
    {
        $this->actingAs(User::factory()->supervisor()->create());
        $invoice = $this->invoice();$preview = InvoiceQuickEdit::preview($invoice, ['diskon' => 10000, 'ppn_auto' => true]);
        $page = Livewire::test(ListInvoices::class);
        $this->assertSame(1, $page->instance()->statusSummary['draft']);
        $page->callTableAction('edit', $invoice, data: ['status' => 'terbit', 'diskon' => 10000, 'ppn_auto' => true])
            ->assertHasNoTableActionErrors()->assertDispatched('invoice-status-updated', invoiceId: $invoice->id);
        $this->assertEquals($preview['total'], $invoice->fresh()->total);
        $this->assertEquals(9900, $invoice->fresh()->ppn);
        $this->assertSame(1, $page->instance()->statusSummary['terbit']);
        $this->assertDatabaseHas('activity_logs', ['record_id' => $invoice->id, 'aksi' => 'invoicing.ubah_status']);
    }

    public function test_issued_invoice_keeps_amounts_locked_and_invalid_status_saves_nothing(): void
    {
        $this->actingAs(User::factory()->supervisor()->create());
        $invoice = $this->invoice('terbit');
        Livewire::test(ListInvoices::class)->callTableAction('edit', $invoice, data: ['status' => 'lunas', 'diskon' => 90000, 'ppn_auto' => false, 'ppn' => 0])
            ->assertHasNoTableActionErrors();
        $this->assertEquals(111000, $invoice->fresh()->total);$this->assertEquals(0, $invoice->fresh()->diskon);
        $this->assertTrue($invoice->fresh()->ppn_auto);
        $invoice->update(['status' => 'draft']);
        Livewire::test(ListInvoices::class)->callTableAction('edit', $invoice, data: ['status' => 'lunas', 'diskon' => 10000])
            ->assertHasTableActionErrors();
        $this->assertSame('draft', $invoice->fresh()->status);$this->assertEquals(0, $invoice->fresh()->diskon);
    }
    public function test_popup_preserves_supervisor_delete_confirmation_and_admin_restriction(): void
    {
        $invoice = $this->invoice();
        foreach (['admin' => false, 'supervisor' => true] as $role => $allowed) {
            $this->actingAs(User::factory()->{$role}()->create());
            $page = Livewire::test(ListInvoices::class)->mountTableAction('edit', $invoice);
            $delete = $page->instance()->getMountedTableAction()->getExtraModalFooterActions()['deleteInvoice'];
            $this->assertSame($allowed, $delete->isVisible());
            $this->assertTrue($delete->shouldOpenModal());
        }
        $this->assertDatabaseHas('invoices', ['id' => $invoice->id]);
    }


    public function test_pph_information_follows_preview_discount_without_reducing_total_or_saving(): void
    {
        $this->actingAs(User::factory()->supervisor()->create());
        $invoice = $this->invoice();
        $invoice->update(['withholds_pph23' => true, 'pph23_rate' => 2]);
        $before = $invoice->fresh()->getAttributes();
        $page = Livewire::test(ListInvoices::class)->mountTableAction('edit', $invoice)
            ->assertSee('Informasi PPh 23')->assertSee('2.000');
        $page->setTableActionData(['diskon' => 10000, 'ppn_auto' => true])
            ->assertSee('1.800')->assertSee('99.900')->assertSee('tidak mengurangi total');
        $this->assertSame($before, $invoice->fresh()->getAttributes());
    }

}
