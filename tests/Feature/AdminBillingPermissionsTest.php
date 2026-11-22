<?php

namespace Tests\Feature;

use App\Filament\Resources\InvoiceResource\Pages\EditInvoice;
use App\Filament\Resources\InvoiceResource\RelationManagers\LinesRelationManager;
use App\Models\Customer;
use App\Models\Invoice;
use App\Models\InvoiceLine;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use Livewire\Livewire;
use Tests\TestCase;

class AdminBillingPermissionsTest extends TestCase
{
    use RefreshDatabase;

    private function invoice(): Invoice
    {
        $customer = Customer::create(['kode' => 'ADMIN', 'nama' => 'PT Uji Akses']);
        $invoice = Invoice::create([
            'customer_id' => $customer->id, 'metode' => 'Sewa Bulanan',
            'periode_awal' => now()->startOfMonth(), 'periode_akhir' => now()->endOfMonth(),
            'subtotal' => 0, 'diskon' => 0, 'ppn' => 0, 'total' => 0,
            'status' => 'draft', 'ppn_auto' => true, 'ppn_rate' => 0, 'dpp_numerator' => 11, 'dpp_denominator' => 12,
        ]);
        $invoice->lines()->create(['deskripsi' => 'Sewa', 'qty' => 1, 'satuan' => 'item', 'tarif' => 100000, 'jumlah' => 100000]);
        $invoice->recalculateTotals();

        return $invoice->fresh();
    }

    public function test_admin_cannot_issue_draft_by_forging_status_in_the_edit_form(): void
    {
        $this->actingAs($admin = User::factory()->admin()->create());
        $invoice = $this->invoice();
        $this->assertFalse($invoice->canTransitionTo('terbit', $admin));
        Livewire::test(EditInvoice::class, ['record' => $invoice->id])
            ->assertFormFieldIsDisabled('status')
            ->assertFormFieldExists('status', fn ($field) => array_keys($field->getOptions()) === ['draft'])
            ->set('data.status', 'terbit')->call('save');
        $this->assertSame('draft', $invoice->fresh()->status);
    }

    public function test_admin_cannot_modify_draft_lines_through_policies_or_direct_table_actions(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $invoice = $this->invoice();
        $line = $invoice->lines()->firstOrFail();
        $this->assertTrue(Gate::allows('view', $line));
        $this->assertFalse(Gate::allows('create', InvoiceLine::class));
        $this->assertFalse(Gate::allows('update', $line));
        $this->assertFalse(Gate::allows('delete', $line));
        $this->assertFalse(Gate::allows('deleteAny', InvoiceLine::class));
        $page = Livewire::test(LinesRelationManager::class, ['ownerRecord' => $invoice, 'pageClass' => EditInvoice::class])
            ->assertTableActionHidden('create')
            ->assertTableActionHidden('edit', $line)
            ->assertTableActionHidden('delete', $line);
        foreach (['create', 'edit', 'delete'] as $action) {
            $page->call('mountTableAction', $action, $action === 'create' ? null : (string) $line->id)
                ->call('callMountedTableAction', ['tarif' => 1, 'jumlah' => 1]);
        }
        $page->call('mountTableBulkAction', 'delete')->call('callMountedTableBulkAction');
        $this->assertModelExists($line);
        $this->assertEquals(100000, $line->fresh()->tarif);
        $this->assertEquals(100000, $line->fresh()->jumlah);
        $this->assertEquals(100000, $invoice->fresh()->total);
        $this->assertSame(1, $invoice->lines()->count());
    }

    public function test_supervisor_keeps_line_adjustment_and_invoice_issuance_access(): void
    {
        $this->actingAs($supervisor = User::factory()->supervisor()->create());
        $invoice = $this->invoice();
        $line = $invoice->lines()->firstOrFail();
        $this->assertTrue(Gate::allows('update', $line));
        $this->assertTrue($invoice->canTransitionTo('terbit', $supervisor));
        Livewire::test(LinesRelationManager::class, ['ownerRecord' => $invoice, 'pageClass' => EditInvoice::class])
            ->callTableAction('edit', $line, data: ['deskripsi' => 'Sewa', 'qty' => 1, 'satuan' => 'item', 'tarif' => 120000, 'jumlah' => 120000])
            ->assertHasNoTableActionErrors();
        $this->assertEquals(120000, $invoice->fresh()->total);
        Livewire::test(EditInvoice::class, ['record' => $invoice->id])
            ->fillForm(['status' => 'terbit'])->call('save')->assertHasNoFormErrors();
        $this->assertSame('terbit', $invoice->fresh()->status);
        $this->assertFalse(Gate::allows('update', $line));
        $this->assertFalse(Gate::allows('delete', $line));
    }

    public function test_open_line_form_cannot_save_after_invoice_is_issued_elsewhere(): void
    {
        $this->actingAs(User::factory()->supervisor()->create());
        $invoice = $this->invoice();
        $line = $invoice->lines()->firstOrFail();
        $page = Livewire::test(LinesRelationManager::class, ['ownerRecord' => $invoice, 'pageClass' => EditInvoice::class])
            ->mountTableAction('edit', $line);
        $invoice->update(['status' => 'terbit']);
        $page->call('callMountedTableAction', ['tarif' => 1, 'jumlah' => 1]);
        $this->assertEquals(100000, $line->fresh()->jumlah);
    }
}
