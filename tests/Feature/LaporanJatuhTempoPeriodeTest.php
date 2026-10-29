<?php

namespace Tests\Feature;

use App\CageStatus;
use App\Filament\Pages\LaporanJatuhTempoPeriode;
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
use App\Services\InvoiceGenerationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Billing C9: halaman "Pratinjau Tagihan Bulan" (dulu Jatuh Tempo Periode) --
 * semua customer, mesin yang sama dengan Generate, dry-run.
 */
class LaporanJatuhTempoPeriodeTest extends TestCase
{
    use RefreshDatabase;

    private int $n = 0;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow('2026-10-05 09:00:00'); // September sudah berakhir, Oktober belum
        $this->actingAs(User::factory()->supervisor()->create());
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function customer(string $kode, ?string $masuk = null, string $type = 'Storage - Pallet', bool $withRate = true): Customer
    {
        $c = Customer::create(['kode' => $kode, 'nama' => "PT {$kode}"]);
        $p = Product::create(['customer_id' => $c->id, 'kode' => "S{$kode}", 'deskripsi' => 'x', 'uom' => 'dus']);

        if ($withRate) {
            RateCard::create(['customer_id' => $c->id, 'product_id' => null, 'pricing_type_id' => PricingType::where('nama', $type)->value('id'), 'tarif' => 150000, 'minimum' => 0]);
        }

        if ($masuk) {
            $this->cage($c, $p, $masuk);
        }

        return $c;
    }

    private function cage(Customer $c, Product $p, string $masuk, ?int $pricingTypeId = null): Cage
    {
        $n = ++$this->n;
        $pallet = PalletType::firstOrCreate(['nama' => 'P'], ['tare_kg' => 20]);
        $asset = CageAsset::create(['kode' => "J-{$n}", 'barcode' => "J-{$n}", 'pallet_type_id' => $pallet->id]);
        $order = InboundOrder::create(['customer_id' => $c->id, 'tanggal' => $masuk]);
        $cage = Cage::create([
            'cage_asset_id' => $asset->id, 'inbound_id' => $order->id, 'product_id' => $p->id, 'customer_id' => $c->id,
            'jumlah_dus_awal' => 10, 'jumlah_dus_sisa' => 10, 'pallet_type_id' => $pallet->id, 'gross_kg' => 120, 'tare_kg' => 20, 'net_kg' => 100,
            'lot_no' => 'L', 'status' => CageStatus::STORED, 'stock_status' => 'Normal', 'tgl_masuk' => $masuk, 'pricing_type_id' => $pricingTypeId,
        ]);
        StockMovement::create(['cage_id' => $cage->id, 'tipe' => 'IN', 'dus' => 10, 'net_kg' => 100, 'tanggal' => $masuk]);

        return $cage;
    }

    private function page(array $props = [])
    {
        return Livewire::test(LaporanJatuhTempoPeriode::class)->set('bulan', $props['bulan'] ?? '2026-09-01')->set('customerId', $props['customerId'] ?? null);
    }

    public function test_default_month_is_the_current_month_and_lists_customers_with_rates_only(): void
    {
        $this->customer('AAA', '2026-10-01');
        $this->customer('TNP', '2026-10-01', withRate: false); // tanpa tarif: tidak ditampilkan

        $t = Livewire::test(LaporanJatuhTempoPeriode::class);

        $this->assertSame('2026-10-01', $t->get('bulan'));
        $this->assertSame(['AAA'], $t->instance()->rows()->pluck('customer.kode')->all());
    }

    public function test_ended_month_shows_ready_status_and_totals_that_equal_generate(): void
    {
        $c = $this->customer('AAA', '2026-09-10');

        $row = $this->page()->instance()->rows()->first();
        $this->assertSame('siap', $row['status']);
        $this->assertNull($row['preview']['blocked']);

        $invoice = app(InvoiceGenerationService::class)->generateForCustomer($c, Carbon::parse('2026-09-15'))->first();
        $this->assertEqualsWithDelta((float) $invoice->total, (float) $row['preview']['total'], 1.0);
    }

    public function test_unfinished_month_shows_not_ended_status(): void
    {
        $this->customer('AAA', '2026-10-01');

        $this->assertSame('belum_berakhir', $this->page(['bulan' => '2026-10-01'])->instance()->rows()->first()['status']);
    }

    public function test_month_after_an_ungenerated_month_is_shown_as_blocked_with_the_month_named(): void
    {
        $this->customer('AAA', '2026-08-10');

        $row = $this->page()->instance()->rows()->first();

        $this->assertSame('diblokir', $row['status']);
        $this->assertStringContainsString('Agustus 2026', $row['preview']['blocked']);
        $this->page()->assertSee('Diblokir (bulan sebelumnya)')->assertSee('Agustus 2026');
    }

    public function test_existing_invoice_is_linked_and_fully_billed_month_shows_generated_status(): void
    {
        $c = $this->customer('AAA', '2026-09-10');
        $invoice = app(InvoiceGenerationService::class)->generateForCustomer($c, Carbon::parse('2026-09-15'))->first();

        $row = $this->page()->instance()->rows()->first();

        $this->assertSame('sudah_ada', $row['status']);
        $this->assertSame($invoice->id, $row['invoice']->id);
        $this->page()->assertSee($invoice->no)->assertSee('Sudah di-generate');
    }

    public function test_draft_with_new_pending_lines_shows_continue_status(): void
    {
        $c = $this->customer('AAA', '2026-09-10');
        app(InvoiceGenerationService::class)->generateForCustomer($c, Carbon::parse('2026-09-15'));
        $this->cage($c, $c->products()->first(), '2026-09-20'); // cage baru ikut September

        $this->assertSame('lanjut_draft', $this->page()->instance()->rows()->first()['status']);
    }

    public function test_warnings_for_cages_that_cannot_be_billed_are_shown(): void
    {
        $c = $this->customer('AAA'); // dua tipe storage, cage tanpa pricing type
        RateCard::create(['customer_id' => $c->id, 'product_id' => null, 'pricing_type_id' => PricingType::where('nama', 'Storage - KG Monthly')->value('id'), 'tarif' => 500, 'minimum' => 0]);
        $this->cage($c, $c->products()->first(), '2026-09-10');

        $this->page()->assertSee('belum punya pricing type')->assertSee('Tidak ada tagihan');
    }

    public function test_month_and_customer_filters_change_the_rows(): void
    {
        $a = $this->customer('AAA', '2026-09-10');
        $this->customer('BBB', '2026-09-12');

        $this->assertSame(['AAA', 'BBB'], $this->page()->instance()->rows()->pluck('customer.kode')->all());
        $this->assertSame(['AAA'], $this->page(['customerId' => $a->id])->instance()->rows()->pluck('customer.kode')->all());
        $this->assertSame('kosong', $this->page(['bulan' => '2026-08-01', 'customerId' => $a->id])->instance()->rows()->first()['status']);
    }

    public function test_page_is_a_dry_run_and_writes_nothing(): void
    {
        $this->customer('AAA', '2026-09-10');
        $cursor = Cage::first()->tgl_tertagih_sampai;

        $this->page()->instance()->rows();

        $this->assertSame(0, Invoice::count());
        $this->assertSame(0, InvoiceLine::count());
        $this->assertSame($cursor, Cage::first()->tgl_tertagih_sampai);
    }

    public function test_page_renders_rows_totals_and_lines_detail(): void
    {
        $customer = $this->customer('AAA', '2026-09-10');

        $this->page()
            ->assertSee($customer->nama)
            ->assertSee('Perkiraan baru')
            ->assertSee('Siap di-generate')
            ->call('openCustomerPreview', $customer->id)
            ->assertSee('Komponen tagihan baru')
            ->assertSee('Subtotal baru');
    }

    public function test_only_back_office_roles_can_open_the_page(): void
    {
        $this->actingAs(User::factory()->forkliftDriver()->create());
        $this->get(LaporanJatuhTempoPeriode::getUrl())->assertForbidden();

        $this->actingAs(User::factory()->admin()->create());
        $this->get(LaporanJatuhTempoPeriode::getUrl())->assertOk();
    }

    public function test_no_dead_tailwind_classes_or_raw_directive_text_leak_to_html(): void
    {
        $this->customer('AAA', '2026-09-10');

        $response = $this->get(LaporanJatuhTempoPeriode::getUrl());

        $response->assertOk();
        foreach (['hover:underline', 'uppercase tracking-wide', '@if(', '@class(', '@style('] as $deadPattern) {
            $response->assertDontSee($deadPattern, false);
        }
    }
    public function test_inline_review_is_read_only_and_clears_when_filters_change(): void
    {
        $customer = $this->customer('AAA', '2026-09-10');
        $this->customer('BBB', '2026-09-12');
        $cursor = Cage::first()->tgl_tertagih_sampai;
        $page = $this->page()->call('openCustomerPreview', $customer->id)
            ->assertSet('previewCustomerId', $customer->id)
            ->assertNotDispatched('open-modal')
            ->assertSee('kent-invoicing-preview-detail', false);
        $page->set('previewSearch', 'BBB')->assertSet('previewCustomerId', null);
        $this->assertSame(['BBB'], $page->instance()->visibleRows->pluck('customer.kode')->all());
        $this->assertDatabaseCount('invoices', 0);
        $this->assertDatabaseCount('invoice_lines', 0);
        $this->assertSame($cursor, Cage::first()->tgl_tertagih_sampai);
    }

    public function test_repeated_blocker_is_only_one_notice(): void
    {
        $preview = ['blocked' => 'Selesaikan gate-out.', 'warnings' => ['Selesaikan gate-out.', 'Periksa tarif.', 'Periksa tarif.']];
        $this->assertSame(['Selesaikan gate-out.', 'Periksa tarif.'], LaporanJatuhTempoPeriode::previewNotices($preview));
    }

    public function test_inline_review_rejects_customer_without_a_visible_rate_preview(): void
    {
        $customer = $this->customer('TNP', withRate: false);
        $this->page()->call('openCustomerPreview', $customer->id)->assertStatus(404);
    }
    public function test_existing_invoice_edits_in_a_centered_preview_modal_without_navigation(): void
    {
        $customer = $this->customer('POPUP', '2026-09-10');
        $invoice = app(InvoiceGenerationService::class)->generateForCustomer($customer, Carbon::parse('2026-09-15'))->first();
        $before = $invoice->getAttributes();
        $page = $this->page()->call('openCustomerPreview', $customer->id)->mountAction('editInvoice')
            ->assertActionMounted('editInvoice')->assertSee('Ubah invoice');
        $this->assertFalse($page->instance()->getMountedAction()->isModalSlideOver());
        $page->setActionData(['diskon' => 1000])->assertSee('Total');
        $this->assertSame($before, $invoice->fresh()->getAttributes());
        $page->callMountedAction()->assertHasNoActionErrors()->assertNoRedirect();
        $this->assertEquals(1000, $invoice->fresh()->diskon);
        $this->assertEquals($invoice->fresh()->total, $page->instance()->selectedPreview['invoice']->total);
    }

}
