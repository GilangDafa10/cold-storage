<?php

namespace Tests\Feature;

use App\Filament\Resources\InvoiceResource\Pages\EditInvoice;
use App\Filament\Resources\InvoiceResource\RelationManagers\LinesRelationManager;
use App\Models\ActivityLog;
use App\Models\Customer;
use App\Models\Invoice;
use App\Models\InvoiceLine;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Billing C1: baris, diskon, dan status invoice dikunci setelah Draft.
 */
class InvoiceLockTest extends TestCase
{
    use RefreshDatabase;

    private function invoice(string $status = 'draft'): Invoice
    {
        $customer = Customer::firstOrCreate(['kode' => 'C1'], ['nama' => 'PT Uji']);
        $invoice = Invoice::create([
            'customer_id' => $customer->id, 'metode' => 'Sewa Bulanan',
            'periode_awal' => now()->startOfMonth(), 'periode_akhir' => now()->endOfMonth(),
            'subtotal' => 0, 'diskon' => 0, 'ppn' => 0, 'total' => 0, 'status' => $status,
            'ppn_auto' => true, 'ppn_rate' => 0, 'dpp_numerator' => 11, 'dpp_denominator' => 12,
        ]);
        InvoiceLine::create(['invoice_id' => $invoice->id, 'deskripsi' => 'Sewa', 'qty' => 1, 'satuan' => 'item', 'tarif' => 100000, 'jumlah' => 100000]);
        $invoice->recalculateTotals();

        return $invoice->fresh();
    }

    private function rm(Invoice $invoice)
    {
        return Livewire::test(LinesRelationManager::class, ['ownerRecord' => $invoice, 'pageClass' => EditInvoice::class]);
    }

    private function edit(Invoice $invoice)
    {
        return Livewire::test(EditInvoice::class, ['record' => $invoice->getRouteKey()]);
    }

    public function test_supervisor_can_adjust_draft_lines_and_total_is_recalculated(): void
    {
        $this->actingAs(User::factory()->supervisor()->create());
        $invoice = $this->invoice();
        $line = $invoice->lines()->first();

        $this->rm($invoice)
            ->callTableAction('create', data: ['deskripsi' => 'Bongkar', 'qty' => 1, 'satuan' => 'item', 'tarif' => 50000, 'jumlah' => 50000])
            ->assertHasNoTableActionErrors();
        $this->assertEquals(150000, $invoice->fresh()->total);

        $this->rm($invoice)
            ->callTableAction('edit', $line, data: ['deskripsi' => 'Sewa', 'qty' => 1, 'satuan' => 'item', 'tarif' => 70000, 'jumlah' => 70000]);
        $this->assertEquals(120000, $invoice->fresh()->total);

        $this->rm($invoice)->callTableAction('delete', $line);
        $this->assertEquals(50000, $invoice->fresh()->total);
    }

    public function test_terbit_and_lunas_lines_are_locked_and_direct_calls_are_rejected(): void
    {
        $this->actingAs(User::factory()->supervisor()->create());

        foreach (['terbit', 'lunas'] as $status) {
            $invoice = $this->invoice($status);
            $line = $invoice->lines()->first();
            $total = $invoice->total;

            $this->rm($invoice)
                ->assertTableActionHidden('create')
                ->assertTableActionHidden('edit', $line)
                ->assertTableActionHidden('delete', $line)
                ->assertSee('baris terkunci');

            // panggilan langsung (bypass UI, callTableAction menolak action tersembunyi
            // di sisi test) tidak boleh berefek
            foreach (['delete', 'edit'] as $nama) {
                $this->rm($invoice)
                    ->call('mountTableAction', $nama, (string) $line->getKey())
                    ->call('callMountedTableAction', ['deskripsi' => 'X', 'qty' => 1, 'satuan' => 'item', 'tarif' => 1, 'jumlah' => 1]);
            }
            $this->rm($invoice)
                ->call('mountTableAction', 'create')
                ->call('callMountedTableAction', ['deskripsi' => 'X', 'qty' => 1, 'satuan' => 'item', 'tarif' => 1, 'jumlah' => 1]);

            $this->assertSame(1, $invoice->lines()->count());
            $this->assertSame('Sewa', $line->fresh()->deskripsi);
            $this->assertEquals($total, $invoice->fresh()->total);
        }
    }

    public function test_diskon_is_locked_when_not_draft_ui_and_server_side(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $invoice = $this->invoice('terbit');

        $this->edit($invoice)->assertFormFieldIsDisabled('diskon');

        $this->edit($invoice)->fillForm(['diskon' => 99999])->call('save');
        $this->assertEquals(0, $invoice->fresh()->diskon);
        $this->assertEquals(100000, $invoice->fresh()->total);
    }

    public function test_diskon_still_editable_in_draft(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $invoice = $this->invoice();

        $this->edit($invoice)->assertFormFieldIsEnabled('diskon')->fillForm(['diskon' => 10000]);

        $this->assertEquals(10000, $invoice->fresh()->diskon);
        $this->assertEquals(90000, $invoice->fresh()->total);
    }

    public function test_forward_transitions_work_for_supervisor_and_are_logged(): void
    {
        $this->actingAs(User::factory()->supervisor()->create());
        $invoice = $this->invoice();

        $this->edit($invoice)->fillForm(['status' => 'terbit'])->call('save')->assertHasNoFormErrors();
        $this->assertSame('terbit', $invoice->fresh()->status);

        $this->edit($invoice->fresh())->fillForm(['status' => 'lunas'])->call('save')->assertHasNoFormErrors();
        $this->assertSame('lunas', $invoice->fresh()->status);

        $this->assertSame(2, ActivityLog::where('aksi', 'invoicing.ubah_status')->where('record_id', $invoice->id)->count());
    }

    public function test_admin_cannot_reopen_but_supervisor_can(): void
    {
        $invoice = $this->invoice('lunas');

        $this->actingAs(User::factory()->admin()->create());
        $this->edit($invoice)->assertFormFieldExists('status', fn ($f) => array_keys($f->getOptions()) === ['lunas']);
        $this->edit($invoice)->fillForm(['status' => 'draft'])->call('save');
        $this->assertSame('lunas', $invoice->fresh()->status, 'Admin: Lunas -> Draft ditolak (opsi maupun sisi simpan)');

        $this->actingAs(User::factory()->supervisor()->create());
        $this->edit($invoice->fresh())->fillForm(['status' => 'draft', 'correction_reason' => 'Tinjauan ulang tagihan oleh Supervisor'])->call('save')->assertHasNoFormErrors();
        $this->assertSame('draft', $invoice->fresh()->status);
    }

    public function test_skipping_draft_to_lunas_is_rejected_for_everyone(): void
    {
        $this->actingAs(User::factory()->supervisor()->create());
        $invoice = $this->invoice();

        $this->edit($invoice)->fillForm(['status' => 'lunas'])->call('save');

        $this->assertSame('draft', $invoice->fresh()->status);
    }

    public function test_transition_rules_on_the_model(): void
    {
        $sup = User::factory()->supervisor()->create();
        $adm = User::factory()->admin()->create();
        $draft = $this->invoice();
        $terbit = $this->invoice('terbit');

        $this->assertFalse($draft->canTransitionTo('terbit', $adm));
        $this->assertTrue($draft->canTransitionTo('terbit', $sup));
        $this->assertFalse($draft->canTransitionTo('lunas', $sup));
        $this->assertTrue($terbit->canTransitionTo('lunas', $adm));
        $this->assertFalse($terbit->canTransitionTo('draft', $adm));
        $this->assertTrue($terbit->canTransitionTo('draft', $sup));
        $this->assertFalse($terbit->canTransitionTo('bogus', $sup));
    }
}
