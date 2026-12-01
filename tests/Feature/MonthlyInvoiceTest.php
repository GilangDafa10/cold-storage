<?php

namespace Tests\Feature;

use App\CageStatus;
use App\Filament\Resources\InvoiceResource\Pages\ListInvoices;
use App\Models\Cage;
use App\Models\CageAsset;
use App\Models\Customer;
use App\Models\InboundOrder;
use App\Models\Invoice;
use App\Models\InvoiceLine;
use App\Models\InvoicePreparation;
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
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Livewire\Livewire;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class MonthlyInvoiceTest extends TestCase
{
    use RefreshDatabase;

    private int $sequence = 0;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2026-11-10 10:00:00', 'Asia/Jakarta'));
    }

    private function month(string $value = '2026-10-01'): Carbon
    {
        return Carbon::parse($value);
    }

    private function customer(string $code, bool $rate = true, string $date = '2026-10-10'): Customer
    {
        $customer = Customer::create(['kode' => $code, 'nama' => 'PT '.$code]);
        $type = PricingType::where('nama', 'Storage - Pallet')->firstOrFail();
        Product::create(['customer_id' => $customer->id, 'kode' => 'SKU-'.$code, 'deskripsi' => 'Barang '.$code, 'uom' => 'dus']);
        if ($rate) {
            RateCard::create(['customer_id' => $customer->id, 'pricing_type_id' => $type->id, 'tarif' => 150000, 'minimum' => 0]);
            RateCard::create(['customer_id' => $customer->id, 'pricing_type_id' => PricingType::where('nama', 'BM-KG')->value('id'), 'tarif' => 0, 'minimum' => 0]);
        }
        $this->cage($customer, $date);

        return $customer;
    }

    private function cage(Customer $customer, string $date = '2026-10-10'): Cage
    {
        $n = ++$this->sequence;
        $pallet = PalletType::firstOrCreate(['nama' => 'Palet Uji'], ['tare_kg' => 20]);
        $asset = CageAsset::create(['kode' => 'M-'.$n, 'barcode' => 'M-'.$n, 'pallet_type_id' => $pallet->id]);
        $in = InboundOrder::create(['customer_id' => $customer->id, 'tanggal' => $date]);
        $cage = Cage::create([
            'cage_asset_id' => $asset->id, 'customer_id' => $customer->id, 'inbound_id' => $in->id,
            'product_id' => $customer->products()->firstOrFail()->id, 'pallet_type_id' => $pallet->id,
            'pricing_type_id' => PricingType::where('nama', 'Storage - Pallet')->value('id'),
            'jumlah_dus_awal' => 10, 'jumlah_dus_sisa' => 10, 'gross_kg' => 120, 'tare_kg' => 20, 'net_kg' => 100,
            'tgl_masuk' => $date, 'lot_no' => 'OCT-'.$n, 'status' => CageStatus::STORED,
        ]);
        StockMovement::create(['cage_id' => $cage->id, 'tipe' => 'IN', 'dus' => 10, 'net_kg' => 100, 'tanggal' => $date]);

        return $cage;
    }

    private function pending(Customer $customer): Pick
    {
        $order = OutboundOrder::create(['customer_id' => $customer->id, 'tanggal' => '2026-10-20', 'status' => 'proses']);
        $line = OutboundLine::create(['outbound_id' => $order->id, 'product_id' => $customer->products()->firstOrFail()->id, 'qty_diminta' => 1, 'uom' => 'dus']);

        return Pick::create(['outbound_id' => $order->id, 'outbound_line_id' => $line->id, 'cage_id' => $customer->cages()->firstOrFail()->id,
            'dus_rencana' => 1, 'dus_aktual' => 1, 'net_kg_keluar' => 10, 'picked_at' => '2026-10-20 12:00:00']);
    }

    private function snapshot(MonthlyInvoiceService $service): array
    {
        return collect($service->review($this->month())['rows'])->where('status', 'ready')->pluck('fingerprint', 'invoice_id')->all();
    }

    public function test_monthly_run_is_idempotent_and_isolates_blocked_customers(): void
    {
        $ready = $this->customer('READY');
        $pending = $this->customer('PENDING');
        $this->pending($pending);
        $this->customer('NO-RATE', false);
        Customer::create(['kode' => 'EMPTY', 'nama' => 'PT Kosong']);
        $service = app(MonthlyInvoiceService::class);
        $outcomes = $service->prepare($this->month())->keyBy('customer_id');
        $this->assertSame('ready', $outcomes[$ready->id]->status);
        $this->assertSame('blocked', $outcomes[$pending->id]->status);
        $this->assertStringContainsString('belum dikonfirmasi', implode(' ', $outcomes[$pending->id]->messages));
        $this->assertSame(2, $outcomes->where('status', 'blocked')->count());
        $this->assertSame(1, $outcomes->where('status', 'empty')->count());
        $this->assertDatabaseCount('invoices', 1);
        $lines = InvoiceLine::count();
        $service->prepare($this->month());
        $this->assertDatabaseCount('invoices', 1);
        $this->assertDatabaseCount('invoice_lines', $lines);
        $this->assertDatabaseCount('invoice_preparations', 4);
        $this->assertSame('draft', Invoice::sole()->status);
        $this->assertSame('2026-10-31', Invoice::sole()->tanggal->toDateString());
        $review = $service->review($this->month());
        $this->assertCount(4, $review['rows']);
        $this->assertStringContainsString('belum ada tarif', implode(' ', collect($review['rows'])->firstWhere('customer', 'NO-RATE — PT NO-RATE')['messages']));
    }

    public function test_bulk_issues_only_reviewed_clean_drafts_and_preserves_issued_and_paid(): void
    {
        $this->actingAs($supervisor = User::factory()->supervisor()->create());
        $this->customer('FIRST');
        $this->customer('SECOND');
        $service = app(MonthlyInvoiceService::class);
        $service->prepare($this->month());
        $snapshot = $this->snapshot($service);
        $totals = Invoice::orderBy('id')->pluck('total', 'id')->all();
        $this->assertSame(2, $service->issue($this->month(), $snapshot, $supervisor)['issued']);
        $this->assertSame(2, Invoice::where('status', 'terbit')->count());
        Invoice::first()->update(['status' => 'lunas']);
        $before = Invoice::orderBy('id')->get()->map->getAttributes()->all();
        $service->prepare($this->month());
        $this->assertSame(0, $service->issue($this->month(), $snapshot, $supervisor)['issued']);
        $this->assertSame($before, Invoice::orderBy('id')->get()->map->getAttributes()->all());
        $this->assertSame($totals, Invoice::orderBy('id')->pluck('total', 'id')->all());
        $this->assertSame(2, InvoicePreparation::where('status', 'issued')->count());
        $this->assertDatabaseHas('activity_logs', ['aksi' => 'invoicing.ubah_status', 'user_id' => $supervisor->id]);
    }

    public function test_pending_exit_created_after_review_is_rechecked_at_issue_time(): void
    {
        $customer = $this->customer('RECHECK');
        $this->actingAs($supervisor = User::factory()->supervisor()->create());
        $service = app(MonthlyInvoiceService::class);
        $service->prepare($this->month());
        $snapshot = $this->snapshot($service);
        $this->pending($customer);
        $result = $service->issue($this->month(), $snapshot, $supervisor);
        $this->assertSame(0, $result['issued']);
        $this->assertStringContainsString('belum dikonfirmasi', $result['skipped'][0]);
        $this->assertSame('draft', Invoice::sole()->status);
    }

    public function test_new_unbilled_charges_require_reprepare_and_a_new_review(): void
    {
        $customer = $this->customer('APPEND');
        $supervisor = User::factory()->supervisor()->create();
        $service = app(MonthlyInvoiceService::class);
        $service->prepare($this->month());
        $snapshot = $this->snapshot($service);
        $before = InvoiceLine::count();
        $this->cage($customer, '2026-10-15');
        $this->assertSame(0, $service->issue($this->month(), $snapshot, $supervisor)['issued']);
        $this->assertDatabaseCount('invoice_lines', $before);
        $service->prepare($this->month());
        $this->assertGreaterThan($before, InvoiceLine::count());
        $this->assertSame(0, $service->issue($this->month(), $snapshot, $supervisor)['issued']);
        $this->assertSame(1, $service->issue($this->month(), $this->snapshot($service), $supervisor)['issued']);
        $this->assertDatabaseCount('invoices', 1);
    }

    public function test_draft_content_changed_since_review_is_not_issued(): void
    {
        $this->customer('CHANGED');
        $supervisor = User::factory()->supervisor()->create();
        $service = app(MonthlyInvoiceService::class);
        $service->prepare($this->month());
        $snapshot = $this->snapshot($service);
        $invoice = Invoice::sole();
        $invoice->update(['diskon' => 1000]);
        $invoice->recalculateTotals();
        $result = $service->issue($this->month(), $snapshot, $supervisor);
        $this->assertSame(0, $result['issued']);
        $this->assertStringContainsString('berubah sejak ditinjau', $result['skipped'][0]);
        $this->assertSame('draft', $invoice->fresh()->status);
        $this->assertSame(1, $service->issue($this->month(), $this->snapshot($service), $supervisor)['issued']);
    }

    public function test_unfinished_month_and_earlier_unbilled_month_are_rejected(): void
    {
        $this->customer('PRIOR', date: '2026-09-10');
        $this->artisan('invoices:prepare-monthly', ['--month' => '2026-11'])->expectsOutputToContain('belum berakhir')->assertExitCode(2);
        $this->artisan('invoices:prepare-monthly', ['--month' => '2026-13'])->assertExitCode(2);
        $service = app(MonthlyInvoiceService::class);
        $result = $service->prepare($this->month())->sole();
        $this->assertSame('blocked', $result->status);
        $this->assertStringContainsString('September 2026', implode(' ', $result->messages));
        $this->assertDatabaseCount('invoices', 0);
        $service->prepare($this->month('2026-09-01'));
        $service->prepare($this->month());
        $this->assertDatabaseCount('invoices', 2);
    }

    public function test_command_defaults_to_previous_wib_month_and_schedule_is_first_day_only(): void
    {
        $this->travelTo(Carbon::parse('2026-12-01 00:10:00', 'Asia/Jakarta'));
        $this->customer('SCHEDULED', date: '2026-11-10');
        $this->artisan('invoices:prepare-monthly')->expectsOutputToContain('Bulan 2026-11: 1 siap')->assertSuccessful();
        $this->assertSame('2026-11-01', Invoice::sole()->billing_month->toDateString());
        $event = collect(app(Schedule::class)->events())->first(fn ($event) => str_contains($event->command ?? '', 'invoices:prepare-monthly'));
        $this->assertNotNull($event);
        $this->assertSame('10 0 1 * *', $event->expression);
        $this->assertSame('Asia/Jakarta', $event->timezone);
        $this->assertTrue($event->withoutOverlapping);
    }

    public function test_missing_rate_and_inconsistent_totals_are_not_clean(): void
    {
        $this->customer('INVALID');
        $supervisor = User::factory()->supervisor()->create();
        $service = app(MonthlyInvoiceService::class);
        $service->prepare($this->month());
        $snapshot = $this->snapshot($service);
        // Simulate pre-existing corrupt storage without passing through the write guard.
        \Illuminate\Support\Facades\DB::table('invoices')->where('id', Invoice::sole()->id)->update(['total' => 1]);
        $this->assertSame(0, $service->issue($this->month(), $snapshot, $supervisor)['issued']);
        $this->assertStringContainsString('Nominal draft', implode(' ', $service->review($this->month())['rows'][0]['messages']));
        Invoice::sole()->recalculateTotals();
        RateCard::query()->delete();
        $this->assertSame(0, $service->issue($this->month(), $snapshot, $supervisor)['issued']);
        $this->assertSame('draft', Invoice::sole()->status);
    }

    public function test_review_shows_a_short_placeholder_for_missing_values_and_rupiah_for_zero(): void
    {
        $row = ['customer' => 'QA', 'status' => 'blocked', 'messages' => [], 'processed_at' => null];
        $html = view('filament.invoices.monthly-review', ['review' => [
            'label' => 'Oktober 2026',
            'rows' => [
                $row + ['invoice_id' => null, 'no' => null, 'total' => null],
                $row + ['invoice_id' => 42, 'no' => 'INV-42', 'total' => 0],
            ],
        ]])->render();
        $document = new \DOMDocument;
        $document->loadHTML($html, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
        $xpath = new \DOMXPath($document);

        foreach ([2, 4] as $column) {
            $cell = "//tbody/tr[1]/td[{$column}]";
            $this->assertSame('-', $xpath->evaluate("normalize-space({$cell})"));
            $this->assertCount(1, $xpath->query("{$cell}/*[@class='wms-empty-value']"));
        }
        $this->assertSame('INV-42', $xpath->evaluate('normalize-space(//tbody/tr[2]/td[2]/a)'));
        $this->assertSame('Rp 0', $xpath->evaluate('normalize-space(//tbody/tr[2]/td[4])'));
    }

    public function test_ui_monthly_generation_and_supervisor_review_issue_flow(): void
    {
        $this->actingAs(User::factory()->supervisor()->create());
        $this->customer('SCREEN');
        Livewire::test(ListInvoices::class)->callAction('prepareMonthly', data: ['bulan' => '2026-10-01'])
            ->assertHasNoActionErrors()->assertNotified('Draft bulanan selesai diproses');
        $this->assertSame('draft', Invoice::sole()->status);
        $page = Livewire::test(ListInvoices::class)->mountAction('issueMonthly')
            ->assertSee('SCREEN')->assertSee('Siap');
        $this->assertNotEmpty($page->get('monthlyReview')['rows'][0]['fingerprint']);
        $page->callMountedAction()->assertHasNoActionErrors()->assertNotified('1 invoice diterbitkan');
        $this->assertSame('terbit', Invoice::sole()->status);
    }

    public function test_customer_failure_is_recorded_and_other_customers_continue(): void
    {
        $failed = $this->customer('FAIL');
        $this->customer('SUCCESS');
        $realEngine = app(InvoiceGenerationService::class);
        $engine = \Mockery::mock($realEngine)->makePartial();
        $this->app->instance(InvoiceGenerationService::class, $engine);
        $engine->shouldReceive('generateForCustomer')->once()->withArgs(fn ($customer) => $customer->id === $failed->id)
            ->andThrow(new \RuntimeException('Simulated error'));
        $engine->shouldReceive('generateForCustomer')->withArgs(fn ($customer) => $customer->id !== $failed->id)
            ->andReturnUsing(fn ($customer, $month) => $realEngine->generateForCustomer($customer, $month));
        $this->artisan('invoices:prepare-monthly')->assertFailed();
        $this->assertDatabaseHas('invoice_preparations', ['customer_id' => $failed->id, 'status' => 'failed']);
        $this->assertDatabaseCount('invoices', 1);
        $this->assertSame('SUCCESS', Invoice::sole()->customer->kode);
    }

    public function test_review_is_read_only_and_does_not_issue_new_drafts_created_after_review(): void
    {
        $first = $this->customer('REVIEWED');
        $supervisor = User::factory()->supervisor()->create();
        $service = app(MonthlyInvoiceService::class);
        $review = $service->review($this->month());
        $this->assertSame('blocked', $review['rows'][0]['status']);
        $this->assertDatabaseCount('invoices', 0);
        $this->assertDatabaseCount('invoice_preparations', 0);
        $service->prepare($this->month());
        $snapshot = $this->snapshot($service);
        $this->customer('ADDED');
        $service->prepare($this->month());
        $this->assertSame(1, $service->issue($this->month(), $snapshot, $supervisor)['issued']);
        $this->assertSame('terbit', Invoice::where('customer_id', $first->id)->sole()->status);
        $this->assertSame(1, Invoice::where('status', 'draft')->count());
    }

    public function test_missing_tariff_can_be_fixed_and_retried_without_duplicates(): void
    {
        $customer = $this->customer('FIX-RATE', false);
        $service = app(MonthlyInvoiceService::class);
        $this->assertSame('blocked', $service->prepare($this->month())->sole()->status);
        RateCard::create(['customer_id' => $customer->id, 'pricing_type_id' => PricingType::where('nama', 'Storage - Pallet')->value('id'), 'tarif' => 150000, 'minimum' => 0]);
        RateCard::create(['customer_id' => $customer->id, 'pricing_type_id' => PricingType::where('nama', 'BM-KG')->value('id'), 'tarif' => 0, 'minimum' => 0]);
        $this->assertSame('ready', $service->prepare($this->month())->sole()->status);
        $service->prepare($this->month());
        $this->assertDatabaseCount('invoices', 1);
        $this->assertDatabaseCount('invoice_preparations', 1);
        $this->assertCount(1, $this->snapshot($service));
    }

    public function test_deactivated_supervisor_cannot_issue_using_an_old_user_instance(): void
    {
        $this->customer('DEACTIVATED');
        $supervisor = User::factory()->supervisor()->create();
        $service = app(MonthlyInvoiceService::class);
        $service->prepare($this->month());
        User::whereKey($supervisor->id)->update(['is_active' => false]);
        $this->expectException(HttpException::class);
        try {
            $service->issue($this->month(), $this->snapshot($service), $supervisor);
        } finally {
            $this->assertSame('draft', Invoice::sole()->status);
        }
    }

    public function test_admin_can_prepare_but_cannot_issue_even_through_service(): void
    {
        $this->actingAs($admin = User::factory()->admin()->create());
        $this->customer('ADMIN');
        Livewire::test(ListInvoices::class)->assertActionHidden('issueMonthly')
            ->callAction('prepareMonthly', data: ['bulan' => '2026-10-01'])->assertHasNoActionErrors();
        $service = app(MonthlyInvoiceService::class);
        $this->expectException(HttpException::class);
        try {
            $service->issue($this->month(), $this->snapshot($service), $admin);
        } finally {
            $this->assertSame('draft', Invoice::sole()->status);
        }
    }
}
