<?php

namespace Tests\Feature;

use App\Filament\Pages\RincianTagihan;
use App\Filament\Resources\InvoiceResource;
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

class InvoicingTableLayoutTest extends TestCase
{
    use RefreshDatabase;

    private function invoice(): Invoice
    {
        $customer = Customer::create(['kode' => 'TABLE-UI', 'nama' => 'PT Tabel Tagihan']);
        $invoice = Invoice::create(['customer_id' => $customer->id, 'metode' => 'Sewa', 'billing_month' => '2026-09-01',
            'periode_awal' => '2026-09-02', 'periode_akhir' => '2026-09-30', 'jatuh_tempo' => '2026-10-31', 'status' => 'draft', 'ppn_auto' => true, 'ppn_rate' => 0, 'dpp_numerator' => 11, 'dpp_denominator' => 12, 'diskon' => 5000]);
        foreach (['Penyimpanan', 'Layanan tambahan'] as $description) {
            InvoiceLine::create(['invoice_id' => $invoice->id, 'deskripsi' => $description, 'qty' => 2, 'satuan' => 'item', 'tarif' => 50000, 'jumlah' => 100000, 'manual' => true]);
        }
        $invoice->recalculateTotals();
        return $invoice->fresh();
    }

    public function test_invoice_summary_keeps_one_row_per_invoice_and_explicit_page_actions(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $invoice = $this->invoice();
        $page = Livewire::test(ListInvoices::class)->assertCountTableRecords(1)->assertTableActionDoesNotExist('recordDetails');
        foreach (['jatuh_tempo', 'subtotal', 'diskon', 'ppn', 'total', 'periode_awal', 'periode_akhir'] as $name) $page->assertTableColumnVisible($name);
        $table = $page->instance()->getTable();
        $this->assertNull($table->getRecordAction($invoice));
        $this->assertNull($table->getRecordUrl($invoice));
        $this->assertSame('Aksi', $table->getActionsColumnLabel());
        foreach (['subtotal', 'diskon', 'ppn', 'total'] as $name) $this->assertSame('end', $table->getColumn($name)->getAlignment());
        $this->assertSame('start', $table->getColumn('customer.nama')->getAlignment());
        $this->assertSame('center', $table->getColumn('status')->getAlignment());
        $this->assertTrue($table->getColumn('metode')->isBadge());
        $this->assertSame('success', $table->getColumn('metode')->record($invoice)->getColor($invoice->metode));
        $this->assertTrue($table->hasToggleableColumns());
        foreach (['rincianTagihan' => 'heroicon-o-list-bullet', 'cetak' => 'heroicon-o-printer', 'edit' => 'heroicon-o-pencil-square'] as $name => $icon) {
            $action = $table->getAction($name)->record($invoice);
            $this->assertTrue($action->isIconButton());
            $this->assertSame($icon, $action->getIcon());
            $this->assertStringContainsString('kent-invoice-table-action', $action->getExtraAttributes()['class']);
            $this->assertStringNotContainsString('wms-table-action--', $action->getExtraAttributes()['class']);
        }
        $this->assertSame(RincianTagihan::getUrl(['invoice' => $invoice->id]), $table->getAction('rincianTagihan')->record($invoice)->getUrl());
        $this->assertNull($table->getAction('edit')->record($invoice)->getUrl());
        $this->assertFalse($table->getAction('edit')->isModalSlideOver());
        $this->assertEquals(200000, $table->getColumn('subtotal')->record($invoice)->getState());
        $this->assertEquals(195000, $table->getColumn('total')->record($invoice)->getState());
        $page->searchTable('PT Tabel')->assertCountTableRecords(1);
        $this->assertDatabaseCount('invoice_lines', 2);
        $this->get(InvoiceResource::getUrl('edit', ['record' => $invoice]))->assertRedirect(InvoiceResource::getUrl('index', ['tableAction' => 'edit', 'tableActionRecord' => $invoice->id]));
    }

    public function test_billing_columns_reset_old_hidden_defaults_once_and_keep_later_choices(): void
    {
        $this->actingAs(User::factory()->supervisor()->create());
        $this->invoice();
        $key = 'tables.'.md5(ListInvoices::class).'_toggled_columns';
        session()->put($key, ['subtotal' => false, 'metode' => false]);
        $page = Livewire::test(ListInvoices::class)->assertSet('toggledTableColumns.subtotal', true)->assertSet('toggledTableColumns.metode', true);
        foreach ($page->instance()->getTable()->getColumns() as $column) {
            $this->assertTrue($column->isToggleable());
            $this->assertFalse($column->isToggledHidden());
        }
        $page->set('toggledTableColumns.subtotal', false);
        Livewire::test(ListInvoices::class)->assertSet('toggledTableColumns.subtotal', false);
    }

    public function test_line_details_keep_snapshots_full_description_and_disabled_cage_for_manual_lines(): void
    {
        $this->actingAs(User::factory()->supervisor()->create());
        $invoice = $this->invoice();
        $line = $invoice->lines()->first();
        $description = str_repeat('Deskripsi lengkap "barang" <b>beku</b> ', 8);
        $line->update(['deskripsi' => $description, 'referensi' => 'IN-UI-22', 'tanggal' => '2026-09-02', 'lokasi' => '2-01-02', 'pallet_no' => 'HIST-22',
            'kg' => 245.5, 'hari' => 29, 'periode_awal' => '2026-09-02', 'periode_akhir' => '2026-09-30', 'basis' => 'per_event_per_day']);
        $page = Livewire::test(LinesRelationManager::class, ['ownerRecord' => $invoice, 'pageClass' => EditInvoice::class, 'fullTable' => true]);
        foreach (['deskripsi', 'referensi', 'tanggal', 'kg', 'lokasi', 'basis', 'satuan', 'manual'] as $name) $page->assertTableColumnVisible($name);
        $table = $page->instance()->getTable();
        foreach (['qty', 'tarif', 'jumlah'] as $name) $this->assertSame('end', $table->getColumn($name)->getAlignment());
        foreach (['hari', 'satuan', 'kg', 'lokasi', 'basis'] as $name) $this->assertSame('center', $table->getColumn($name)->getAlignment());
        foreach (['layanan', 'deskripsi', 'referensi'] as $name) $this->assertSame('start', $table->getColumn($name)->getAlignment());
        $this->assertTrue($table->getColumn('basis')->isBadge());
        $this->assertSame('info', $table->getColumn('basis')->record($line)->getColor($line->basis));
        $this->assertNull($table->getRecordAction($line));
        $this->assertNull($table->getColumn('cage')->getAction());
        $page->assertTableColumnStateSet('cage', 'HIST-22', $line)
            ->assertTableColumnStateSet('deskripsi', $description, $line)
            ->assertTableColumnStateSet('lokasi', '2-01-02', $line)
            ->assertTableActionDisabled('lihatCage', $line);
        foreach (['lihatCage' => 'heroicon-o-cube', 'edit' => 'heroicon-o-pencil-square', 'delete' => 'heroicon-o-trash'] as $name => $icon) {
            $action = $table->getAction($name)->record($line);
            $this->assertSame($icon, $action->getIcon());
            $this->assertStringContainsString('kent-invoice-table-action', $action->getExtraAttributes()['class']);
            $this->assertStringNotContainsString('wms-table-action--', $action->getExtraAttributes()['class']);
        }
        $this->assertNull($table->getAction('lihatCage')->record($line)->getUrl());
        $this->assertFalse($table->getColumn('deskripsi')->record($line)->getExtraAttributeBag()->has('x-html'));
        $page->searchTable('IN-UI-22')->assertCountTableRecords(1);
        $this->assertEquals(195000, $invoice->fresh()->total);
        $this->assertDatabaseCount('invoice_lines', 2);
    }
}
