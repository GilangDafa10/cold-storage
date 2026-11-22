<?php

namespace Tests\Feature;

use App\Filament\Pages\RincianTagihan;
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

class RincianTagihanTest extends TestCase
{
    use RefreshDatabase;

    private function invoice(string $code, string $status = 'draft'): Invoice
    {
        $customer = Customer::create(['kode' => $code, 'nama' => 'PT '.$code]);
        $invoice = Invoice::create(['customer_id' => $customer->id, 'metode' => 'Month', 'periode_awal' => '2026-09-01', 'periode_akhir' => '2026-09-30', 'status' => $status, 'ppn_auto' => true, 'ppn_rate' => 0, 'dpp_numerator' => 11, 'dpp_denominator' => 12]);
        InvoiceLine::create(['invoice_id' => $invoice->id, 'deskripsi' => 'Layanan '.$code, 'qty' => 1, 'satuan' => 'item', 'tarif' => 123000, 'jumlah' => 123000]);
        $invoice->recalculateTotals();
        return $invoice->fresh();
    }

    public function test_selected_invoice_url_and_change_are_read_only(): void
    {
        $this->actingAs(User::factory()->supervisor()->create());
        $one = $this->invoice('FIRST');
        $two = $this->invoice('SECOND');
        $page = Livewire::withQueryParams(['invoice' => $one->id])->test(RincianTagihan::class)
            ->assertSet('invoiceId', $one->id)->assertSee('PT FIRST')->assertSee('123.000');
        $page->assertSet('customerId', $one->customer_id)
            ->set('customerId', $two->customer_id)->assertSet('invoiceId', null)
            ->set('invoiceId', $two->id);
        $this->assertSame($two->id, $page->instance()->selectedInvoice->id);
        $this->assertDatabaseCount('invoices', 2);
        $this->assertDatabaseCount('invoice_lines', 2);
        $this->assertEquals(123000, $one->fresh()->total);
    }

    public function test_company_selection_scopes_invoice_options_and_clears_details_and_actions(): void
    {
        $this->actingAs(User::factory()->supervisor()->create());
        $one = $this->invoice('COMPANY-A');
        $two = $this->invoice('COMPANY-B');
        $page = Livewire::withQueryParams(['invoice' => $one->id])->test(RincianTagihan::class);
        $this->assertSame([$one->id], $page->instance()->invoiceOptions->modelKeys());
        $page->set('customerId', $two->customer_id)->assertSet('invoiceId', null)
            ->assertSee('Pilih nomor invoice untuk melihat rincian tagihan.')
            ->assertActionHidden('exportCharges')->assertActionHidden('invoiceDocument')->assertActionHidden('createCharge');
        $this->assertSame([$two->id], $page->instance()->invoiceOptions->modelKeys());
        $this->assertNull($page->instance()->selectedInvoice);
        $page->set('invoiceId', $two->id)->assertActionVisible('invoiceDocument');
        $page->set('customerId', null)->assertSet('invoiceId', null)
            ->assertSee('Pilih perusahaan dahulu');
        $this->assertCount(0, $page->instance()->invoiceOptions);
        $this->assertDatabaseCount('invoice_lines', 2);
        $this->assertEquals(123000, $two->fresh()->total);
    }

    public function test_company_url_waits_for_an_invoice_and_mismatches_are_rejected(): void
    {
        $this->actingAs(User::factory()->supervisor()->create());
        $one = $this->invoice('URL-A');
        $two = $this->invoice('URL-B');
        Livewire::withQueryParams(['company' => $one->customer_id])->test(RincianTagihan::class)
            ->assertSet('customerId', $one->customer_id)->assertSet('invoiceId', null);
        Livewire::withQueryParams(['company' => $one->customer_id, 'invoice' => $two->id])
            ->test(RincianTagihan::class)->assertNotFound();
        Livewire::withQueryParams(['invoice' => $one->id])->test(RincianTagihan::class)
            ->set('invoiceId', $two->id)->assertNotFound();
        Livewire::withQueryParams(['company' => 999999])->test(RincianTagihan::class)->assertNotFound();
    }

    public function test_full_table_is_scoped_to_invoice_and_keeps_locked_actions(): void
    {
        $this->actingAs(User::factory()->supervisor()->create());
        $one = $this->invoice('FIRST', 'terbit');
        $two = $this->invoice('SECOND');
        Livewire::test(LinesRelationManager::class, ['ownerRecord' => $one, 'pageClass' => EditInvoice::class, 'fullTable' => true])
            ->assertCanSeeTableRecords($one->lines)->assertCanNotSeeTableRecords($two->lines)
            ->assertTableColumnVisible('periode_awal')->assertTableColumnVisible('tarif')
            ->assertTableActionExists('exportExcel')->assertTableActionHidden('create')
            ->assertTableActionHidden('edit', $one->lines->first())
            ->assertTableActionHidden('delete', $one->lines->first());
    }

    public function test_draft_manual_line_reuses_existing_recalculation_on_full_table(): void
    {
        $this->actingAs(User::factory()->supervisor()->create());
        $invoice = $this->invoice('MANUAL');
        Livewire::test(LinesRelationManager::class, ['ownerRecord' => $invoice, 'pageClass' => EditInvoice::class, 'fullTable' => true])
            ->callTableAction('create', data: ['deskripsi' => 'Penyesuaian', 'qty' => 1, 'satuan' => 'item', 'tarif' => 1234, 'jumlah' => 1234])
            ->assertHasNoTableActionErrors();
        $this->assertDatabaseHas('invoice_lines', ['invoice_id' => $invoice->id, 'deskripsi' => 'Penyesuaian', 'manual' => true]);
        $this->assertEquals(124234, $invoice->fresh()->total);
    }

    public function test_row_charge_action_links_to_selected_invoice_tab(): void
    {
        $this->actingAs(User::factory()->supervisor()->create());
        $invoice = $this->invoice('LINK');
        $page = Livewire::test(ListInvoices::class)->assertTableActionDoesNotExist('recordDetails');
        $action = $page->instance()->getTable()->getAction('rincianTagihan')->record($invoice);
        $this->assertSame(RincianTagihan::getUrl(['invoice' => $invoice->id]), $action->getUrl());
        $page->assertDontSee('Layanan LINK');
    }

    public function test_missing_invoice_is_rejected_and_floor_role_has_no_access(): void
    {
        $this->actingAs(User::factory()->supervisor()->create());
        Livewire::withQueryParams(['invoice' => 999999])->test(RincianTagihan::class)->assertNotFound();
        $this->actingAs(User::factory()->forkliftDriver()->create());
        $this->get(RincianTagihan::getUrl())->assertForbidden();
    }

    public function test_header_actions_mount_the_selected_invoice_table_actions_only(): void
    {
        $this->actingAs(User::factory()->supervisor()->create());
        $invoice = $this->invoice('HEADER');
        $other = $this->invoice('OTHER');
        $page = Livewire::test(LinesRelationManager::class, ['ownerRecord' => $invoice, 'pageClass' => EditInvoice::class, 'fullTable' => true]);
        $page->call('openChargeAction', $other->id, 'create')->assertSet('mountedTableActions', []);
        $page->call('openChargeAction', $invoice->id, 'exportExcel')->assertTableActionMounted('exportExcel');
        $page->call('unmountTableAction');
        $page->call('openChargeAction', $invoice->id, 'create')->assertTableActionMounted('create');
        $this->assertDatabaseCount('invoice_lines', 2);
    }

    public function test_header_manual_action_rechecks_role_and_invoice_lock(): void
    {
        $invoice = $this->invoice('LOCKED', 'terbit');
        $this->actingAs(User::factory()->supervisor()->create());
        Livewire::test(LinesRelationManager::class, ['ownerRecord' => $invoice, 'pageClass' => EditInvoice::class, 'fullTable' => true])
            ->call('openChargeAction', $invoice->id, 'create')->assertForbidden();
        $invoice->update(['status' => 'draft']);
        $this->actingAs(User::factory()->admin()->create());
        Livewire::test(LinesRelationManager::class, ['ownerRecord' => $invoice, 'pageClass' => EditInvoice::class, 'fullTable' => true])
            ->call('openChargeAction', $invoice->id, 'create')->assertForbidden();
        $this->assertDatabaseCount('invoice_lines', 1);
    }

    public function test_header_action_cannot_mount_unapproved_actions(): void
    {
        $this->actingAs(User::factory()->supervisor()->create());
        $invoice = $this->invoice('WHITELIST');
        Livewire::test(LinesRelationManager::class, ['ownerRecord' => $invoice, 'pageClass' => EditInvoice::class, 'fullTable' => true])
            ->call('openChargeAction', $invoice->id, 'delete')->assertForbidden();
        $this->assertDatabaseCount('invoice_lines', 1);
    }

    public function test_confirmed_delete_reuses_native_delete_and_recalculates_only_the_selected_invoice(): void
    {
        $this->actingAs(User::factory()->supervisor()->create());
        $invoice = $this->invoice('FAST-DELETE');
        $other = $this->invoice('KEEP-DELETE');
        $line = $invoice->lines()->first();
        $page = Livewire::test(LinesRelationManager::class, ['ownerRecord' => $invoice, 'pageClass' => EditInvoice::class, 'fullTable' => true]);
        $this->assertModelExists($line);
        $page->call('deleteConfirmedCharge', $line->id)
            ->assertDispatched('invoice-lines-updated', invoiceId: $invoice->id);
        $this->assertModelMissing($line);
        $this->assertEquals(0, $invoice->fresh()->total);
        $this->assertEquals(123000, $other->fresh()->total);
        $this->assertSame(1, $other->lines()->count());
    }

    public function test_confirmed_delete_rejects_other_invoice_records_and_an_invoice_issued_after_render(): void
    {
        $this->actingAs(User::factory()->supervisor()->create());
        $invoice = $this->invoice('DELETE-SCOPE');
        $other = $this->invoice('DELETE-OTHER');
        Livewire::test(LinesRelationManager::class, ['ownerRecord' => $invoice, 'pageClass' => EditInvoice::class, 'fullTable' => true])
            ->call('deleteConfirmedCharge', $other->lines()->first()->id)->assertNotFound();
        $page = Livewire::test(LinesRelationManager::class, ['ownerRecord' => $invoice, 'pageClass' => EditInvoice::class, 'fullTable' => true]);
        $invoice->update(['status' => 'terbit']);
        $page->call('deleteConfirmedCharge', $invoice->lines()->first()->id)->assertForbidden();
        $this->assertDatabaseCount('invoice_lines', 2);
    }

    public function test_confirmed_delete_rejects_admin_and_compact_table_requests(): void
    {
        $invoice = $this->invoice('DELETE-ROLE');
        $line = $invoice->lines()->first();
        $this->actingAs(User::factory()->admin()->create());
        Livewire::test(LinesRelationManager::class, ['ownerRecord' => $invoice, 'pageClass' => EditInvoice::class, 'fullTable' => true])
            ->call('deleteConfirmedCharge', $line->id)->assertForbidden();
        $this->actingAs(User::factory()->supervisor()->create());
        Livewire::test(LinesRelationManager::class, ['ownerRecord' => $invoice, 'pageClass' => EditInvoice::class])
            ->call('deleteConfirmedCharge', $line->id)->assertForbidden();
        $this->assertModelExists($line);
    }

    public function test_toolbar_search_can_be_cleared_after_no_matches_without_leaking_other_invoices(): void
    {
        $this->actingAs(User::factory()->supervisor()->create());
        $invoice = $this->invoice('SEARCH');
        $other = $this->invoice('PRIVATE');
        $page = Livewire::test(LinesRelationManager::class, ['ownerRecord' => $invoice, 'pageClass' => EditInvoice::class, 'fullTable' => true]);
        $page->searchTable('PRIVATE')->assertCanNotSeeTableRecords($other->lines)
            ->assertCanNotSeeTableRecords($invoice->lines)->assertSee('Tidak ada hasil pencarian')
            ->assertSee('type="search"', false);
        $page->searchTable('')->assertCanSeeTableRecords($invoice->lines)->assertCanNotSeeTableRecords($other->lines);
    }

    public function test_inline_filters_handle_billed_days_and_dates_without_crossing_invoices(): void
    {
        $this->actingAs(User::factory()->supervisor()->create());
        $invoice = $this->invoice('FILTERS');
        $other = $this->invoice('OTHER-FILTERS');
        $credit = $invoice->lines()->first();
        $credit->update(['periode_awal' => '2026-09-01', 'periode_akhir' => '2026-09-30',
            'manual' => true, 'jenis_baris' => 'manual', 'hari' => 0, 'qty' => 0, 'tarif' => 0, 'jumlah' => -100]);
        $service = InvoiceLine::create(['invoice_id' => $invoice->id, 'deskripsi' => 'Inbound tambahan',
            'jenis_baris' => 'inbound', 'manual' => false, 'periode_awal' => '2026-09-05', 'periode_akhir' => '2026-09-20',
            'hari' => 25, 'qty' => 2, 'satuan' => 'item', 'tarif' => 500, 'jumlah' => 1000]);
        $page = Livewire::test(LinesRelationManager::class, ['ownerRecord' => $invoice, 'pageClass' => EditInvoice::class, 'fullTable' => true]);
        $page->filterTable('service', 'manual')->assertCanSeeTableRecords([$credit])->assertCanNotSeeTableRecords([$service]);
        $page->call('removeTableFilters')->filterTable('service', 'kind:inbound')
            ->assertCanSeeTableRecords([$service])->assertCanNotSeeTableRecords([$credit]);
        foreach (['periode_awal' => '2026-09-02', 'periode_akhir' => '2026-09-25'] as $filter => $value) {
            $page->call('removeTableFilters')->filterTable($filter, ['value' => $value])
                ->assertCanSeeTableRecords([$service])->assertCanNotSeeTableRecords([$credit]);
        }
        $page->call('removeTableFilters')->filterTable('hari', ['value' => 0])
            ->assertCanSeeTableRecords([$credit])->assertCanNotSeeTableRecords([$service])
            ->assertCanNotSeeTableRecords($other->lines);
        $page->call('removeTableFilters')->filterTable('hari', ['value' => 25])
            ->assertCanSeeTableRecords([$service])->assertCanNotSeeTableRecords([$credit])
            ->assertCanNotSeeTableRecords($other->lines)
            ->assertTableColumnStateSet('hari', 25, $service);
        $page->filterTable('periode_awal', ['value' => '2026-09-05'])
            ->filterTable('periode_akhir', ['value' => '2026-09-20'])
            ->assertCanSeeTableRecords([$service]);
        $page->filterTable('periode_akhir', ['value' => '2026-09-19'])
            ->assertCanNotSeeTableRecords([$service, $credit]);
        $page->searchTable('NO-MATCH')->call('removeTableFilters')->assertSet('tableSearch', '')
            ->assertCanSeeTableRecords([$credit, $service])->assertCanNotSeeTableRecords($other->lines);
        $this->assertEquals(-100, $credit->fresh()->jumlah);
        $this->assertSame(25, $service->fresh()->hari);
    }
}
