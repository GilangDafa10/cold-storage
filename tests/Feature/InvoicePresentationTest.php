<?php

namespace Tests\Feature;

use App\Filament\Resources\InvoiceResource\Pages\EditInvoice;
use App\Filament\Resources\InvoiceResource\Pages\ListInvoices;
use App\Filament\Resources\InvoiceResource\RelationManagers\LinesRelationManager;
use App\Models\Customer;
use App\Models\Invoice;
use App\Models\InvoiceLine;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class InvoicePresentationTest extends TestCase
{
    use RefreshDatabase;

    private function invoice(string $status = 'draft', ?string $number = null): Invoice
    {
        $customer = Customer::firstOrCreate(['kode' => 'INVOICE-UI'], ['nama' => 'Pelanggan UI']);
        $invoice = Invoice::create([
            'no' => $number, 'customer_id' => $customer->id, 'metode' => 'Sewa Bulanan',
            'periode_awal' => now()->startOfMonth(), 'periode_akhir' => now()->endOfMonth(),
            'status' => $status, 'diskon' => 0, 'ppn' => 0, 'ppn_auto' => true, 'ppn_rate' => 0, 'dpp_numerator' => 11, 'dpp_denominator' => 12,
        ]);
        InvoiceLine::create(['invoice_id' => $invoice->id, 'deskripsi' => 'Penyimpanan', 'qty' => 1, 'satuan' => 'item', 'tarif' => 100000, 'jumlah' => 100000]);
        $invoice->recalculateTotals();

        return $invoice->fresh();
    }

    public function test_summary_counts_all_matching_rows_and_follows_filter_and_search(): void
    {
        $this->actingAs(User::factory()->supervisor()->create());
        foreach (range(1, 12) as $i) {
            $this->invoice($i <= 8 ? 'draft' : ($i <= 10 ? 'terbit' : 'lunas'), sprintf('UI-%04d', $i));
        }
        $page = Livewire::test(ListInvoices::class);
        $this->assertSame(['total' => 12, 'draft' => 8, 'terbit' => 2, 'lunas' => 2], $page->instance()->statusSummary);
        $page->filterTable('status', 'terbit');
        $this->assertSame(['total' => 2, 'draft' => 0, 'terbit' => 2, 'lunas' => 0], $page->instance()->statusSummary);
        $page->searchTable('UI-0009');
        $this->assertSame(['total' => 1, 'draft' => 0, 'terbit' => 1, 'lunas' => 0], $page->instance()->statusSummary);
        $page->call('removeTableFilters')->assertSet('tableSearch', '');
        $this->assertSame(12, $page->instance()->statusSummary['total']);
        $page->filterTable('belum_lunas', ['isActive' => 1]);
        $this->assertSame(10, $page->instance()->statusSummary['total']);
        $page->filterTable('status', 'lunas');
        $this->assertSame(0, $page->instance()->statusSummary['total']);
        $page->call('removeTableFilters');
        $this->assertSame(12, $page->instance()->statusSummary['total']);
    }

    public function test_line_update_refreshes_totals_without_discarding_unsaved_dates(): void
    {
        $this->actingAs(User::factory()->supervisor()->create());
        $invoice = $this->invoice();
        $page = Livewire::test(EditInvoice::class, ['record' => $invoice->id])
            ->fillForm(['jatuh_tempo' => '2026-11-22']);
        InvoiceLine::create(['invoice_id' => $invoice->id, 'deskripsi' => 'Bongkar muat', 'qty' => 1, 'satuan' => 'item', 'tarif' => 50000, 'jumlah' => 50000]);
        $invoice->recalculateTotals();
        $page->call('refreshInvoiceSummary', $invoice->id)
            ->assertSet('data.jatuh_tempo', '2026-11-22')
            ->assertSee('Rp 150.000');
        $this->assertEquals(150000, $page->instance()->getRecord()->total);
        $this->assertNull($invoice->fresh()->jatuh_tempo);
    }

    public function test_manual_line_notifies_parent_after_recalculating_and_status_changes_lock_the_table(): void
    {
        $this->actingAs(User::factory()->supervisor()->create());
        $invoice = $this->invoice();
        $lines = Livewire::test(LinesRelationManager::class, ['ownerRecord' => $invoice, 'pageClass' => EditInvoice::class]);
        $lines->callTableAction('create', data: ['deskripsi' => 'Layanan tambahan', 'qty' => 1, 'satuan' => 'item', 'tarif' => 50000, 'jumlah' => 50000])
            ->assertHasNoTableActionErrors()
            ->assertDispatched('invoice-lines-updated', invoiceId: $invoice->id);
        $this->assertEquals(150000, $invoice->fresh()->total);
        $invoice->update(['status' => 'terbit']);
        $lines->call('refreshInvoiceLock', $invoice->id)
            ->assertTableActionHidden('create')
            ->assertTableActionHidden('edit', $invoice->lines()->first());
    }

    public function test_valid_status_save_notifies_child_and_renders_the_lock_context(): void
    {
        $this->actingAs(User::factory()->supervisor()->create());
        $invoice = $this->invoice();
        Livewire::test(EditInvoice::class, ['record' => $invoice->id])
            ->fillForm(['status' => 'terbit'])->call('save')
            ->assertHasNoFormErrors()
            ->assertDispatched('invoice-status-updated', invoiceId: $invoice->id)
            ->assertSee('baris, diskon, dan pengaturan PPN terkunci')
            ->assertSee('Anda dapat membuka kembali ke Draft');
    }
}
