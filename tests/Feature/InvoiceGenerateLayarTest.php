<?php

namespace Tests\Feature;

use App\CageStatus;
use App\Filament\Resources\InvoiceResource;
use App\Filament\Resources\InvoiceResource\Pages\ListInvoices;
use App\Models\Cage;
use App\Models\CageAsset;
use App\Models\Customer;
use App\Models\InboundOrder;
use App\Models\Invoice;
use App\Models\InvoiceLine;
use App\Models\PalletType;
use App\Models\PricingType;
use App\Models\Product;
use App\Models\RateCard;
use App\Models\StockMovement;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Billing C8b: layar Generate -- pilihan Bulan Tagihan, Generate Semua Customer, Pratinjau.
 */
class InvoiceGenerateLayarTest extends TestCase
{
    use RefreshDatabase;

    private int $n = 0;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow('2026-10-05 09:00:00');
        $this->actingAs(User::factory()->supervisor()->create());
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_generate_bookmark_is_ready_on_first_render_and_does_not_reopen_after_cancel(): void
    {
        $customer = $this->customer('BOOKMARK', '2026-09-01');
        $page = Livewire::withQueryParams(['action' => 'generate', 'customer' => $customer->id, 'month' => '2026-09-01'])
            ->test(ListInvoices::class)
            ->assertActionMounted('generate')
            ->assertSet('defaultAction', null)
            ->assertSet('mountedActionsData.0.customer_id', $customer->id)
            ->assertSet('mountedActionsData.0.bulan', '2026-09-01');
        $this->assertSame(0, Invoice::count(), 'Opening the bookmark must not generate an invoice.');
        $page->call('unmountAction')->assertActionNotMounted('generate')
            ->call('$refresh')->assertActionNotMounted('generate')
            ->mountAction('generate')->assertActionMounted('generate');
    }

    public function test_admin_can_open_generate_bookmark_without_issuing_an_invoice(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        Livewire::withQueryParams(['action' => 'generate'])->test(ListInvoices::class)
            ->assertActionMounted('generate')->assertActionHidden('issueMonthly');
        $this->assertSame(0, Invoice::count());
    }

    private function customer(string $kode, string $masuk, string $type = 'Storage - Pallet'): Customer
    {
        $c = Customer::create(['kode' => $kode, 'nama' => "PT {$kode}"]);
        $p = Product::create(['customer_id' => $c->id, 'kode' => "S{$kode}", 'deskripsi' => 'x', 'uom' => 'dus']);
        RateCard::create(['customer_id' => $c->id, 'product_id' => null, 'pricing_type_id' => PricingType::where('nama', $type)->value('id'), 'tarif' => 150000, 'minimum' => 0]);

        $n = ++$this->n;
        $pallet = PalletType::firstOrCreate(['nama' => 'P'], ['tare_kg' => 20]);
        $asset = CageAsset::create(['kode' => "L-{$n}", 'barcode' => "L-{$n}", 'pallet_type_id' => $pallet->id]);
        $order = InboundOrder::create(['customer_id' => $c->id, 'tanggal' => $masuk]);
        $cage = Cage::create([
            'cage_asset_id' => $asset->id, 'inbound_id' => $order->id, 'product_id' => $p->id, 'customer_id' => $c->id,
            'jumlah_dus_awal' => 10, 'jumlah_dus_sisa' => 10, 'pallet_type_id' => $pallet->id, 'gross_kg' => 120, 'tare_kg' => 20, 'net_kg' => 100,
            'lot_no' => 'L', 'status' => CageStatus::STORED, 'stock_status' => 'Normal', 'tgl_masuk' => $masuk,
        ]);
        StockMovement::create(['cage_id' => $cage->id, 'tipe' => 'IN', 'dus' => 10, 'net_kg' => 100, 'tanggal' => $masuk]);

        return $c;
    }

    public function test_month_options_cover_current_and_previous_23_months_and_default_is_last_month(): void
    {
        $opsi = InvoiceResource::bulanOptions();

        $this->assertCount(24, $opsi);
        $this->assertSame(['2026-10-01' => 'Oktober 2026', '2026-09-01' => 'September 2026'], array_slice($opsi, 0, 2, true));
        $this->assertArrayHasKey('2024-11-01', $opsi);
    }

    public function test_admin_can_generate_draft_for_the_chosen_month_but_not_an_unfinished_month(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $c = $this->customer('AAA', '2026-09-10');

        Livewire::test(ListInvoices::class)
            ->callAction('generate', data: ['customer_id' => $c->id, 'bulan' => '2026-10-01'])
            ->assertNotified('Generate ditolak');
        $this->assertSame(0, Invoice::count());

        Livewire::test(ListInvoices::class)
            ->callAction('generate', data: ['customer_id' => $c->id, 'bulan' => '2026-09-01'])
            ->assertNotified();
        $this->assertSame('AAA-202609', Invoice::firstOrFail()->billing_reference);
        $this->assertSame('draft', Invoice::firstOrFail()->status);
    }

    public function test_only_new_header_actions_are_available(): void
    {
        Livewire::test(ListInvoices::class)->assertActionExists('generate')->assertActionExists('exportEFaktur')
            ->assertTableActionDoesNotExist('generate')->assertTableActionDoesNotExist('generateSemua')
            ->assertTableActionDoesNotExist('pratinjau')->assertTableActionDoesNotExist('exportEFaktur');
    }

    private function preview(Customer $customer, string $month)
    {
        return Livewire::test(ListInvoices::class)->mountAction('generate')
            ->setActionData(['customer_id' => $customer->id, 'bulan' => $month])
            ->call('refreshInvoicePreview', (string) $customer->id, $month)->assertHasNoActionErrors();
    }

    public function test_live_preview_does_not_save_and_cancelling_discards_the_flow(): void
    {
        $customer = $this->customer('AAA', '2026-09-10');
        $page = $this->preview($customer, '2026-09-01')
            ->assertSee('Total Pratinjau')->assertSee('belum disimpan');
        $this->assertNotNull($page->get('preview'));
        $this->assertSame(0, Invoice::count());
        $this->assertSame(0, InvoiceLine::count());
        $this->assertNull(Cage::first()->tgl_tertagih_sampai);
        $page->unmountAction()->assertActionNotMounted('generate');
        $this->assertSame(0, Invoice::count());
    }

    public function test_changing_the_period_clears_the_old_preview_and_reopening_starts_fresh(): void
    {
        $customer = $this->customer('AAA', '2026-09-10');
        $page = $this->preview($customer, '2026-09-01')
            ->setActionData(['bulan' => '2026-10-01'])
            ->call('refreshInvoicePreview', (string) $customer->id, '2026-10-01');
        $this->assertSame('Oktober 2026', $page->get('preview')['bulan']);
        $this->assertStringContainsString('September 2026', $page->get('preview')['blocked']);
        $page->unmountAction()->mountAction('generate')->assertSet('preview', null);
        $this->assertDatabaseCount('invoices', 0);
    }

    public function test_customer_and_month_changes_refresh_preview_and_clearing_selection_disables_submit(): void
    {
        $customer = $this->customer('LIVE', '2026-09-10');
        $page = Livewire::test(ListInvoices::class)->mountAction('generate')
            ->set('mountedActionsData.0.customer_id', (string) $customer->id);
        $this->assertSame('September 2026', $page->get('preview')['bulan']);
        $page->set('mountedActionsData.0.bulan', '2026-10-01');
        $this->assertSame('Oktober 2026', $page->get('preview')['bulan']);
        $this->assertTrue($page->instance()->getMountedAction()->getModalSubmitAction()->isDisabled());
        $page->set('mountedActionsData.0.customer_id', null)->assertSet('preview', null);
        $this->assertTrue($page->instance()->getMountedAction()->getModalSubmitAction()->isDisabled());
        $this->assertDatabaseCount('invoices', 0);
    }

    public function test_generation_recalculates_rates_changed_after_preview(): void
    {
        $customer = $this->customer('AAA', '2026-09-10');
        $page = $this->preview($customer, '2026-09-01');
        $oldSubtotal = $page->get('preview')['subtotal'];
        RateCard::where('customer_id', $customer->id)->update(['tarif' => 200000]);
        $page->callMountedAction()->assertHasNoActionErrors();
        $invoice = Invoice::sole();
        $this->assertGreaterThan($oldSubtotal, (float) $invoice->subtotal);
        $this->assertSame('draft', $invoice->status);
    }

    public function test_current_month_can_be_previewed_but_draft_generation_is_blocked(): void
    {
        $customer = $this->customer('AAA', '2026-10-01');
        $page = $this->preview($customer, '2026-10-01')->assertSee('belum berakhir');
        $this->assertTrue($page->instance()->getMountedAction()->getModalSubmitAction()->isDisabled());
        $page->callMountedAction()->assertNotified('Generate ditolak');
        $this->assertSame(0, Invoice::count());
    }

    public function test_preview_shows_the_blocking_month_message(): void
    {
        $customer = $this->customer('AAA', '2026-08-10');
        $this->preview($customer, '2026-09-01')->assertSee('Agustus 2026')->assertSee('di-generate lebih dulu');
        $this->assertSame(0, Invoice::count());
    }

    public function test_admin_generates_draft_after_preview_with_matching_totals(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $customer = $this->customer('AAA', '2026-09-10');
        $page = $this->preview($customer, '2026-09-01');
        $preview = $page->get('preview');
        $page->callMountedAction()->assertHasNoActionErrors();
        $invoice = Invoice::firstOrFail();
        $this->assertSame('draft', $invoice->status);
        $this->assertEqualsWithDelta((float) $invoice->subtotal, $preview['subtotal'], 0.01);
        $this->assertEqualsWithDelta((float) $invoice->total, $preview['total'], 1.0);
    }
}
