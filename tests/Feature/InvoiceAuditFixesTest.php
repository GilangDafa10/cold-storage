<?php

namespace Tests\Feature;

use App\CageStatus;
use App\Filament\Pages\LaporanJatuhTempoPeriode;
use App\Filament\Pages\RincianTagihan;
use App\Filament\Resources\InvoiceResource;
use App\Filament\Resources\InvoiceResource\Pages\EditInvoice;
use App\Filament\Resources\InvoiceResource\Pages\ListInvoices;
use App\Filament\Resources\InvoiceResource\RelationManagers\LinesRelationManager;
use App\Models\Cage;
use App\Models\CageAsset;
use App\Models\Customer;
use App\Models\InboundOrder;
use App\Models\Invoice;
use App\Models\OutboundLine;
use App\Models\OutboundOrder;
use App\Models\PalletType;
use App\Models\Pick;
use App\Models\PricingType;
use App\Models\Product;
use App\Models\RateCard;
use App\Models\StockMovement;
use App\Models\User;
use App\Services\InvoiceGenerationService;
use App\Services\MonthlyInvoiceService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\TestCase;

class InvoiceAuditFixesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2026-11-10 10:00:00', 'Asia/Jakarta'));
        $this->actingAs(User::factory()->supervisor()->create());
    }

    private function customer(): Customer
    {
        $customer = Customer::create(['kode' => 'AUDIT', 'nama' => 'PT Audit Invoice']);
        Product::create(['customer_id' => $customer->id, 'kode' => 'SKU-AUDIT', 'deskripsi' => 'Barang uji', 'uom' => 'dus']);
        foreach (['Storage - Pallet' => 150000, 'BM-KG' => 0] as $name => $rate) {
            RateCard::create(['customer_id' => $customer->id, 'pricing_type_id' => PricingType::where('nama', $name)->value('id'), 'tarif' => $rate, 'minimum' => 0]);
        }
        $this->cage($customer);

        return $customer;
    }

    private function cage(Customer $customer): Cage
    {
        $pallet = PalletType::firstOrCreate(['nama' => 'Palet Audit'], ['tare_kg' => 20]);
        $n = CageAsset::count() + 1;
        $asset = CageAsset::create(['kode' => 'AUD-'.$n, 'barcode' => 'AUD-'.$n, 'pallet_type_id' => $pallet->id]);
        $order = InboundOrder::create(['customer_id' => $customer->id, 'tanggal' => '2026-10-10']);
        $cage = Cage::create(['cage_asset_id' => $asset->id, 'inbound_id' => $order->id, 'customer_id' => $customer->id,
            'product_id' => $customer->products()->firstOrFail()->id, 'pallet_type_id' => $pallet->id,
            'pricing_type_id' => PricingType::where('nama', 'Storage - Pallet')->value('id'),
            'gross_kg' => 120, 'tare_kg' => 20, 'net_kg' => 100, 'jumlah_dus_awal' => 10, 'jumlah_dus_sisa' => 10,
            'lot_no' => 'AUD', 'tgl_masuk' => '2026-10-10', 'status' => CageStatus::STORED]);
        StockMovement::create(['cage_id' => $cage->id, 'tipe' => 'IN', 'dus' => 10, 'net_kg' => 100, 'tanggal' => '2026-10-10']);

        return $cage;
    }

    private function draft(): Invoice
    {
        $customer = $this->customer();
        app(MonthlyInvoiceService::class)->prepare(Carbon::parse('2026-10-01'));

        return Invoice::where('customer_id', $customer->id)->firstOrFail();
    }

    private function pending(Invoice $invoice): void
    {
        $order = OutboundOrder::create(['customer_id' => $invoice->customer_id, 'tanggal' => '2026-10-20', 'status' => 'proses']);
        $cage = $invoice->customer->cages()->firstOrFail();
        $line = OutboundLine::create(['outbound_id' => $order->id, 'product_id' => $cage->product_id, 'qty_diminta' => 1, 'uom' => 'dus']);
        Pick::create(['outbound_id' => $order->id, 'outbound_line_id' => $line->id, 'cage_id' => $cage->id,
            'dus_rencana' => 1, 'dus_aktual' => 1, 'net_kg_keluar' => 10, 'picked_at' => '2026-10-20 12:00:00']);
    }

    public function test_individual_legacy_and_bulk_issue_share_the_pending_exit_guard(): void
    {
        $invoice = $this->draft();
        $this->pending($invoice);
        Livewire::test(ListInvoices::class)->callTableAction('edit', $invoice, data: ['status' => 'terbit'])->assertHasTableActionErrors(['status']);
        Livewire::test(EditInvoice::class, ['record' => $invoice->id])->fillForm(['status' => 'terbit'])->call('save')->assertHasFormErrors(['status']);
        $this->assertSame('blocked', collect(app(MonthlyInvoiceService::class)->review(Carbon::parse('2026-10-01'))['rows'])->firstWhere('invoice_id', $invoice->id)['status']);
        $this->assertSame('draft', $invoice->fresh()->status);
    }

    public function test_new_unbilled_charges_block_individual_issue_until_reprepared(): void
    {
        $invoice = $this->draft();
        $this->cage($invoice->customer);
        Livewire::test(ListInvoices::class)->callTableAction('edit', $invoice, data: ['status' => 'terbit'])->assertHasTableActionErrors(['status']);
        app(MonthlyInvoiceService::class)->prepare(Carbon::parse('2026-10-01'));
        Livewire::test(ListInvoices::class)->callTableAction('edit', $invoice->fresh(), data: ['status' => 'terbit'])->assertHasNoTableActionErrors();
        $this->assertSame('terbit', $invoice->fresh()->status);
    }

    public function test_empty_drafts_cannot_be_issued(): void
    {
        $invoice = $this->draft();
        // Deliberately construct an invalid historical fixture without using the protected UI deletion.
        DB::table('invoice_lines')->where('invoice_id', $invoice->id)->delete();
        $invoice->recalculateTotals();
        Livewire::test(ListInvoices::class)->callTableAction('edit', $invoice, data: ['status' => 'terbit'])->assertHasTableActionErrors(['status']);
        $this->assertSame('draft', $invoice->fresh()->status);
    }

    public function test_invalid_discount_and_tax_save_nothing(): void
    {
        $invoice = $this->draft();
        $before = $invoice->getAttributes();
        Livewire::test(ListInvoices::class)->callTableAction('edit', $invoice, data: ['diskon' => (float) $invoice->subtotal + 1])->assertHasTableActionErrors(['diskon']);
        Livewire::test(ListInvoices::class)->callTableAction('edit', $invoice, data: ['ppn_auto' => false, 'ppn' => -5000])->assertHasTableActionErrors(['ppn']);
        $this->assertSame($before, $invoice->fresh()->getAttributes());
    }

    public function test_stale_popup_preserves_newer_discount_and_its_own_unsaved_input(): void
    {
        $invoice = $this->draft();
        $first = Livewire::test(ListInvoices::class)->mountTableAction('edit', $invoice);
        $second = Livewire::test(ListInvoices::class)->mountTableAction('edit', $invoice);
        $first->setTableActionData(['diskon' => 10000])->callMountedTableAction()->assertHasNoTableActionErrors();
        $second->setTableActionData(['jatuh_tempo' => '2026-12-01'])->callMountedTableAction()->assertHasTableActionErrors(['status'])->assertTableActionMounted('edit');
        $this->assertEquals(10000, $invoice->fresh()->diskon);
        $this->assertNotSame('2026-12-01', $invoice->fresh()->jatuh_tempo->toDateString());
        $this->assertSame('2026-12-01', $second->get('mountedTableActionsData')[0]['jatuh_tempo']);
    }

    public function test_generated_invoice_and_line_deletion_is_blocked_in_policy_and_model(): void
    {
        $invoice = $this->draft();
        $line = $invoice->lines()->where('basis', 'period_based')->firstOrFail();
        $cursor = $invoice->customer->cages()->firstOrFail()->tgl_tertagih_sampai;
        $this->assertFalse(Gate::allows('delete', $invoice));
        $this->assertFalse(Gate::allows('delete', $line));
        foreach ([$line, $invoice] as $record) {
            try {
                $record->delete();
                $this->fail('Billing history must remain available.');
            } catch (ValidationException $error) {
                $this->assertArrayHasKey('invoice', $error->errors());
            }
        }
        $this->assertNotNull($line->fresh());
        $this->assertNotNull($invoice->fresh());
        $this->assertEquals($cursor, $invoice->customer->cages()->firstOrFail()->tgl_tertagih_sampai);
        $this->assertTrue(app(InvoiceGenerationService::class)->generateForCustomer($invoice->customer, Carbon::parse('2026-10-01'))->isEmpty());
    }

    public function test_generated_draft_amounts_can_still_be_corrected_atomically(): void
    {
        $invoice = $this->draft();
        $line = $invoice->lines()->where('basis', 'period_based')->firstOrFail();
        $page = Livewire::test(LinesRelationManager::class, ['ownerRecord' => $invoice, 'pageClass' => EditInvoice::class, 'fullTable' => true]);
        $page->assertTableActionHidden('delete', $line)->callTableAction('edit', $line, data: ['jumlah' => 100000])->assertHasNoTableActionErrors();
        $this->assertEquals(100000, $invoice->fresh()->subtotal);
        $before = $invoice->fresh()->getAttributes();
        $page->callTableAction('create', data: ['deskripsi' => 'Penyesuaian invalid', 'qty' => 1, 'satuan' => 'item', 'tarif' => -999999, 'jumlah' => -999999])->assertHasTableActionErrors();
        $this->assertSame($before, $invoice->fresh()->getAttributes());
        $this->assertDatabaseMissing('invoice_lines', ['deskripsi' => 'Penyesuaian invalid']);
    }

    public function test_invoice_counter_does_not_reuse_deleted_numbers_and_seeds_existing_maximum(): void
    {
        $customer = Customer::create(['kode' => 'NUMBER', 'nama' => 'Nomor']);
        $data = ['customer_id' => $customer->id, 'metode' => 'Manual', 'periode_awal' => '2026-10-01', 'periode_akhir' => '2026-10-31'];
        $one = Invoice::create($data);
        $two = Invoice::create($data);
        $three = Invoice::create($data);
        $two->delete();
        $four = Invoice::create($data);
        $this->assertStringEndsWith('-0004', $four->no);
        $this->assertNotSame($one->no, $four->no);
        $this->assertNotSame($three->no, $four->no);
        DB::table('invoice_number_sequences')->delete();
        Invoice::create(['no' => 'INV-261110-0010'] + $data);
        $this->assertSame('INV-261110-0011', Invoice::nextInvoiceNumber());
        Schema::drop('invoice_number_sequences');
        $migration = require glob(database_path('migrations/*_create_invoice_number_sequences_table.php'))[0];
        $migration->up();
        $this->assertEquals(10, DB::table('invoice_number_sequences')->where('series', 'INV-261110-')->value('last_number'));
    }

    public function test_status_badges_follow_search_and_filters_independently_of_active_tab(): void
    {
        $invoice = $this->draft();
        $other = Customer::create(['kode' => 'OTHER', 'nama' => 'Perusahaan Lain']);
        Invoice::create(['customer_id' => $other->id, 'metode' => 'Manual', 'periode_awal' => '2026-10-01', 'periode_akhir' => '2026-10-31', 'status' => 'lunas']);
        $page = Livewire::test(ListInvoices::class)->filterTable('customer_id', $invoice->customer_id)->assertCountTableRecords(1);
        $this->assertEquals(1, $page->instance()->getCachedTabs()['all']->getBadge());
        $this->assertEquals(0, $page->instance()->getCachedTabs()['lunas']->getBadge());
        $page->set('activeTab', 'lunas')->assertCountTableRecords(0);
        $this->assertEquals(1, $page->instance()->getCachedTabs()['draft']->getBadge());
        $page->searchTable('TIDAK ADA');
        $this->assertEquals(0, $page->instance()->getCachedTabs()['all']->getBadge());
    }

    public function test_preview_link_preserves_customer_and_month_and_refreshes_preview(): void
    {
        $this->travelTo(Carbon::parse('2026-12-10 10:00:00', 'Asia/Jakarta'));
        $customer = $this->customer();
        $url = InvoiceResource::getUrl('index', ['action' => 'generate', 'customer' => $customer->id, 'month' => '2026-10-01']);
        Livewire::test(LaporanJatuhTempoPeriode::class)->set('bulan', '2026-10-01')->call('openCustomerPreview', $customer->id)->assertSeeHtml('href="'.e($url).'"');
        $page = Livewire::withQueryParams(['customer' => $customer->id, 'month' => '2026-10-01'])->test(ListInvoices::class)->mountAction('generate');
        $this->assertEquals($customer->id, $page->get('mountedActionsData')[0]['customer_id']);
        $this->assertSame('2026-10-01', $page->get('mountedActionsData')[0]['bulan']);
        $this->assertNotEmpty($page->get('preview')['lines']);
        $this->assertDatabaseCount('invoices', 0);
    }

    public function test_read_feedback_is_present_on_all_invoice_tabs_and_monthly_table_uses_tokens(): void
    {
        $invoice = $this->draft();
        foreach ([ListInvoices::class, LaporanJatuhTempoPeriode::class, RincianTagihan::class] as $page) {
            Livewire::test($page)->assertSeeHtml('invoice-read-feedback')->assertSee('Coba lagi');
        }
        $review = app(MonthlyInvoiceService::class)->review(Carbon::parse('2026-10-01'));
        $html = view('filament.invoices.monthly-review', compact('review'))->render();
        $this->assertStringContainsString('kent-monthly-review-table', $html);
        $this->assertStringNotContainsString('font-size:14px', $html);
        $this->assertStringNotContainsString('#dce5e2', $html);
        $this->assertSame('draft', $invoice->fresh()->status);
    }
}
