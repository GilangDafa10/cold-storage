<?php

namespace Tests\Feature;

use App\Filament\Resources\CustomerResource;
use App\Filament\Resources\CustomerResource\Pages\ListCustomers;
use App\Filament\Resources\InboundOrderResource;
use App\Filament\Resources\InvoiceResource;
use App\Filament\Resources\InvoiceResource\Pages\ListInvoices;
use App\Filament\Resources\InvoiceResource\Pages\EditInvoice;
use App\Livewire\RecordDrawer;
use App\Models\Customer;
use App\Models\InboundOrder;
use App\Models\Invoice;
use App\Models\InvoiceLine;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class RecordDrawerNavigationTest extends TestCase
{
    use RefreshDatabase;

    private function invoice(): Invoice
    {
        $customer = Customer::create(['kode' => 'DRAWER-INV', 'nama' => 'Drawer invoice']);
        $invoice = Invoice::create(['customer_id' => $customer->id, 'metode' => 'Month', 'periode_awal' => '2026-09-01', 'periode_akhir' => '2026-09-30', 'status' => 'draft', 'ppn_auto' => false]);
        InvoiceLine::create(['invoice_id' => $invoice->id, 'deskripsi' => 'Baris detail lengkap', 'qty' => 1, 'satuan' => 'item', 'tarif' => 123000, 'jumlah' => 123000]);
        $invoice->recalculateTotals();

        return $invoice->fresh();
    }

    public function test_legacy_edit_url_redirects_to_the_list_with_the_correct_drawer(): void
    {
        $this->actingAs(User::factory()->supervisor()->create());
        $customer = Customer::create(['kode' => 'LINK', 'nama' => 'Uji bookmark']);
        $this->get(CustomerResource::getUrl('edit', ['record' => $customer]))->assertRedirect(CustomerResource::getUrl('index', ['tableAction' => 'edit', 'tableActionRecord' => $customer->id]));
        $order = InboundOrder::create(['customer_id' => $customer->id, 'tanggal' => today()]);
        $this->get(InboundOrderResource::getUrl('edit', ['record' => $order]))->assertRedirect(InboundOrderResource::getUrl('index', ['tableAction' => 'edit', 'tableActionRecord' => $order->id]));
    }

    public function test_customer_updates_inside_drawer_without_redirecting(): void
    {
        $this->actingAs(User::factory()->supervisor()->create());
        $customer = Customer::create(['kode' => 'EDIT', 'nama' => 'Sebelum']);
        $page = Livewire::test(ListCustomers::class)->mountTableAction('recordDetails', $customer);
        $footer = $page->instance()->getMountedTableAction()->getModalFooterActions();
        $this->assertArrayNotHasKey('view', $footer);
        $this->assertNull($footer['edit']->getUrl());
        $this->assertTrue($footer['edit']->isModalSlideOver());
        $page->callTableAction(['recordDetails', 'edit'], $customer, data: ['kode' => 'EDIT', 'nama' => 'Sesudah', 'alamat' => 'Alamat baru'])
            ->assertHasNoTableActionErrors()->assertNoRedirect();
        $this->assertSame('Sesudah', $customer->fresh()->nama);
    }

    public function test_invoice_list_uses_page_actions_while_shared_context_keeps_existing_guards(): void
    {
        $this->actingAs(User::factory()->supervisor()->create());
        $invoice = $this->invoice();
        Livewire::test(ListInvoices::class)->assertTableActionDoesNotExist('recordDetails')
            ->assertDontSee('Baris detail lengkap')->assertSee('123.000');
        $page = Livewire::test(RecordDrawer::class)->call('open', 'invoice', $invoice->id)
            ->assertActionMounted('details')->assertDontSee('Baris detail lengkap');
        $page->callAction(['details', 'edit'], data: ['status' => 'terbit', 'periode_awal' => '2026-09-01', 'periode_akhir' => '2026-09-30'])
            ->assertHasNoActionErrors()->assertNoRedirect();
        $this->assertSame('terbit', $invoice->fresh()->status);
        $this->assertDatabaseHas('activity_logs', ['aksi' => 'invoicing.ubah_status', 'record_id' => $invoice->id]);
    }

    public function test_admin_cannot_issue_invoice_from_page(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $invoice = $this->invoice();
        Livewire::test(EditInvoice::class, ['record' => $invoice->id])->fillForm(['status' => 'terbit'])->call('save');
        $this->assertSame('draft', $invoice->fresh()->status);
    }

    public function test_invoice_page_delete_requires_existing_permission_and_confirmation(): void
    {
        $invoice = $this->invoice();
        foreach (['supervisor' => true, 'admin' => false] as $role => $allowed) {
            $this->actingAs(User::factory()->{$role}()->create());
            $page = Livewire::test(EditInvoice::class, ['record' => $invoice->id]);
            if ($allowed) {
                $page->assertActionVisible('delete');
                $action = $page->instance()->getAction('delete');
                $this->assertTrue($action->shouldOpenModal());
            } else {
                $page->assertActionHidden('delete');
            }
        }
        $this->assertDatabaseHas('invoices', ['id' => $invoice->id]);
    }

    public function test_drawer_rechecks_access_and_does_not_trust_client_kind_or_record(): void
    {
        $invoice = $this->invoice();
        $this->actingAs(User::factory()->forkliftDriver()->create());
        Livewire::test(RecordDrawer::class)->call('open', 'invoice', $invoice->id)->assertForbidden();
        $this->get(InvoiceResource::getUrl('edit', ['record' => $invoice]))->assertForbidden();
    }
}
