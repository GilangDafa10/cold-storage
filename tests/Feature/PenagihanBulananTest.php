<?php

namespace Tests\Feature;

use App\CageStatus;
use App\Models\Cage;
use App\Models\CageAsset;
use App\Models\Customer;
use App\Models\InboundOrder;
use App\Models\Invoice;
use App\Models\InvoiceLine;
use App\Models\OutboundLine;
use App\Models\OutboundOrder;
use App\Models\PalletType;
use App\Models\Pick;
use App\Models\PricingType;
use App\Models\Product;
use App\Models\RateCard;
use App\Models\StockMovement;
use App\Models\User;
use App\Services\Billing\BillingBlocked;
use App\Services\InvoiceGenerationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Billing C8: generate bulanan -- KB8 (bulan harus berakhir), R9 (berurutan),
 * KB7 (item terlambat ikut bulan berikutnya), R10, peralihan data lama, pratinjau.
 */
class PenagihanBulananTest extends TestCase
{
    use RefreshDatabase;

    private Customer $customer;

    private Product $product;

    private int $n = 0;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow('2026-10-05 09:00:00'); // Sep 2026 sudah berakhir, Okt belum
        $this->actingAs(User::factory()->supervisor()->create());
        $this->customer = Customer::create(['kode' => 'C1', 'nama' => 'PT Uji']);
        $this->product = Product::create(['customer_id' => $this->customer->id, 'kode' => 'SKU1', 'deskripsi' => 'x', 'uom' => 'dus']);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function rate(string $type, float $tarif): void
    {
        RateCard::create([
            'customer_id' => $this->customer->id, 'product_id' => null, 'pricing_type_id' => PricingType::where('nama', $type)->value('id'),
            'tarif' => $tarif, 'minimum' => 0,
        ]);
    }

    private function cage(string $masuk, float $kg = 100): Cage
    {
        $n = ++$this->n;
        $pallet = PalletType::firstOrCreate(['nama' => 'P'], ['tare_kg' => 20]);
        $asset = CageAsset::create(['kode' => "M-{$n}", 'barcode' => "M-{$n}", 'pallet_type_id' => $pallet->id]);
        $order = InboundOrder::create(['customer_id' => $this->customer->id, 'tanggal' => $masuk]);
        $cage = Cage::create([
            'cage_asset_id' => $asset->id, 'inbound_id' => $order->id, 'product_id' => $this->product->id, 'customer_id' => $this->customer->id,
            'jumlah_dus_awal' => 10, 'jumlah_dus_sisa' => 10, 'pallet_type_id' => $pallet->id, 'gross_kg' => $kg + 20, 'tare_kg' => 20, 'net_kg' => $kg,
            'lot_no' => 'L', 'status' => CageStatus::STORED, 'stock_status' => 'Normal', 'tgl_masuk' => $masuk,
        ]);
        StockMovement::create(['cage_id' => $cage->id, 'tipe' => 'IN', 'dus' => 10, 'net_kg' => $kg, 'tanggal' => $masuk]);

        return $cage;
    }

    private function gen(string $bulan, bool $strict = true)
    {
        return app(InvoiceGenerationService::class)->generateForCustomer($this->customer, Carbon::parse($bulan), $strict);
    }

    public function test_batch_preview_matches_individual_results_and_generation_reloads_ledger(): void
    {
        $this->rate('Storage - Pallet', 150000);
        $this->cage('2026-09-10');
        $other = Customer::create(['kode' => 'C2', 'nama' => 'Tanpa tagihan']);
        $month = Carbon::parse('2026-09-01');
        $service = app(InvoiceGenerationService::class);
        $individual = $service->previewForCustomer($this->customer, $month);
        $batch = $service->previewForCustomers(collect([$this->customer, $other]), $month);

        $this->assertEquals($individual, $batch[$this->customer->id]);
        $this->assertSame([], $batch[$other->id]['lines']);
        $this->assertSame(0, Invoice::count(), 'Preview must remain read-only');
        $service->generateForCustomer($this->customer, $month);
        $after = $service->previewForCustomers(collect([$this->customer]), $month);
        $this->assertSame([], $after[$this->customer->id]['lines'], 'Reload ledger after generation');
        $this->assertSame(1, Invoice::count());
    }

    public function test_billing_preview_query_count_does_not_grow_per_cage(): void
    {
        $this->rate('Storage - Pallet', 150000);
        $this->cage('2026-09-10');
        $service = app(InvoiceGenerationService::class);
        $month = Carbon::parse('2026-09-01');
        DB::enableQueryLog();
        $service->previewForCustomers(collect([$this->customer]), $month);
        $single = count(DB::getQueryLog());
        DB::disableQueryLog();
        for ($i = 0; $i < 19; $i++) {
            $this->cage('2026-09-10');
        }
        DB::flushQueryLog();
        DB::enableQueryLog();
        $batch = $service->previewForCustomers(collect([$this->customer]), $month);
        $many = count(DB::getQueryLog());
        DB::disableQueryLog();

        $this->assertCount(20, $batch[$this->customer->id]['lines']);
        $this->assertLessThanOrEqual($single + 1, $many, 'Twenty cages must not cause per-row SQL');
        $this->assertLessThan(35, $many);
    }

    // ---- KB8

    public function test_month_that_has_not_ended_cannot_be_generated_but_an_ended_one_can(): void
    {
        $this->rate('Storage - Pallet', 150000);
        $this->cage('2026-10-01');

        try {
            $this->gen('2026-10-03');
            $this->fail('Oktober belum berakhir, harus ditolak');
        } catch (BillingBlocked $e) {
            $this->assertStringContainsString('belum berakhir', $e->getMessage());
        }
        $this->assertSame(0, Invoice::count());

        $this->cage('2026-09-10');
        $this->assertCount(1, $this->gen('2026-09-03'), 'September sudah berakhir');
    }

    public function test_last_day_of_month_is_still_unfinished_and_first_of_next_month_is_finished(): void
    {
        $this->rate('Storage - Pallet', 150000);
        $this->cage('2026-09-10');

        Carbon::setTestNow('2026-09-30 23:00:00');
        $this->expectException(BillingBlocked::class);
        try {
            $this->gen('2026-09-15');
        } finally {
            Carbon::setTestNow('2026-10-01 00:00:00');
            $this->assertCount(1, $this->gen('2026-09-15'));
        }
    }

    // ---- R9

    public function test_months_must_be_billed_in_order_and_the_message_names_the_month(): void
    {
        $this->rate('Storage - Pallet', 150000);
        $this->cage('2026-08-10');

        try {
            $this->gen('2026-09-15'); // Agustus belum punya invoice tetapi masih punya tagihan
            $this->fail('harus diblokir R9');
        } catch (BillingBlocked $e) {
            $this->assertStringContainsString('Agustus 2026', $e->getMessage());
            $this->assertStringContainsString('di-generate lebih dulu', $e->getMessage());
        }
        $this->assertSame(0, Invoice::count(), 'tidak ada efek samping (kursor/baris) saat diblokir');
        $this->assertNull(Cage::first()->tgl_tertagih_sampai);

        $agustus = $this->gen('2026-08-15');
        $this->assertCount(1, $agustus);
        $this->assertCount(1, $this->gen('2026-09-15'), 'setelah Agustus di-generate, September boleh');
        $this->assertSame(['C1-202608', 'C1-202609'], Invoice::orderBy('billing_month')->pluck('billing_reference')->all());
    }

    public function test_an_earlier_month_that_is_fully_billed_or_empty_does_not_block(): void
    {
        $this->rate('Storage - Pallet', 150000);
        $this->cage('2026-09-10'); // tidak ada apa pun di Agustus

        $this->assertCount(1, $this->gen('2026-09-15'));
    }

    public function test_earlier_month_with_an_invoice_of_any_status_does_not_block(): void
    {
        $this->rate('Storage - Pallet', 150000);
        $this->cage('2026-08-10');
        $this->gen('2026-08-15')->first()->update(['status' => 'lunas']);

        $this->assertCount(1, $this->gen('2026-09-15'));
    }

    // ---- KB7 / R10

    public function test_late_item_for_a_closed_month_goes_into_the_next_invoice_and_the_closed_one_is_untouched(): void
    {
        $this->rate('Storage - Pallet', 150000);
        $this->rate('Inbound - Pallet', 25000);
        $this->cage('2026-08-10');
        $agustus = $this->gen('2026-08-15')->first();
        $agustus->update(['status' => 'terbit']);
        $barisAgustus = $agustus->lines()->count();

        // order inbound bertanggal Agustus baru dicatat belakangan
        $this->cage('2026-08-25');

        $september = $this->gen('2026-09-15');

        $this->assertCount(1, $september);
        $this->assertSame($barisAgustus, $agustus->fresh()->lines()->count(), 'R10: invoice Agustus yang Terbit tidak berubah');
        $inbound = $september->first()->lines()->where('jenis_baris', 'inbound')->get();
        $this->assertCount(1, $inbound, 'inbound Agustus yang terlambat ikut invoice September');
        $this->assertSame('2026-08-25', $inbound->first()->tanggal->toDateString(), 'tetap bertanggal Agustus');
    }

    public function test_generating_a_month_whose_invoice_is_already_terbit_changes_nothing_and_warns(): void
    {
        $this->rate('Storage - Pallet', 150000);
        $this->cage('2026-09-10');
        $inv = $this->gen('2026-09-15')->first();
        $inv->update(['status' => 'terbit']);
        $this->cage('2026-09-20');
        $service = app(InvoiceGenerationService::class);

        $hasil = $service->generateForCustomer($this->customer, Carbon::parse('2026-09-15'));

        $this->assertCount(0, $hasil);
        $this->assertSame(1, Invoice::count());
        $this->assertStringContainsString($inv->no, implode(' ', $service->warnings));
    }

    // ---- basis harian per bulan

    public function test_daily_basis_bills_each_month_separately_and_sequentially_without_double_counting(): void
    {
        $this->rate('Storage - KG Daily', 20);
        $cage = $this->cage('2026-08-20', 800);

        $agustus = $this->gen('2026-08-15')->first();
        $sisaAgu = $agustus->lines()->where('jenis_baris', 'sewa_harian_sisa')->sole();
        $this->assertSame(12, $sisaAgu->hari, '20..31 Agustus inklusif');
        $this->assertEquals(800 * 12 * 20.0, (float) $sisaAgu->jumlah);

        $september = $this->gen('2026-09-15')->first();
        $sisaSep = $september->lines()->where('jenis_baris', 'sewa_harian_sisa')->sole();
        $this->assertSame(30, $sisaSep->hari);
        $this->assertEquals(800 * 30 * 20.0, (float) $sisaSep->jumlah);
        $this->assertSame(2, InvoiceLine::where('cage_id', $cage->id)->count());
    }

    public function test_exit_is_billed_on_gate_out_date_and_picked_but_not_gated_out_is_still_stored(): void
    {
        $this->rate('Storage - KG Daily', 20);
        $cage = $this->cage('2026-09-01', 500);
        $order = OutboundOrder::create(['customer_id' => $this->customer->id, 'tanggal' => '2026-09-05']);
        $line = OutboundLine::create(['outbound_id' => $order->id, 'product_id' => $this->product->id, 'qty_diminta' => 1, 'uom' => 'dus']);
        $pick = Pick::create(['outbound_id' => $order->id, 'outbound_line_id' => $line->id, 'cage_id' => $cage->id, 'dus_rencana' => 1, 'picked_at' => '2026-09-05 08:00:00']);
        StockMovement::create(['cage_id' => $cage->id, 'tipe' => 'OUT', 'dus' => 1, 'net_kg' => 200, 'tanggal' => '2026-09-05', 'ref_type' => 'pick', 'ref_id' => $pick->id]);

        // belum gate-out -> masih tersimpan: seluruh 500 kg ditagih 30 hari, tanpa baris keluar
        $preview = app(InvoiceGenerationService::class)->previewForCustomer($this->customer, Carbon::parse('2026-09-15'));
        $this->assertSame(['sewa_harian_sisa'], collect($preview['lines'])->pluck('jenis')->all());
        $this->assertEquals(500 * 30 * 20.0, $preview['lines'][0]['jumlah']);

        // gate-out 12 Sep -> baris keluar 200 kg x 12 hari + sisa 300 kg x 30 hari
        $pick->update(['gateout_at' => '2026-09-12 10:00:00']);
        $lines = $this->gen('2026-09-15')->first()->lines;
        $keluar = $lines->firstWhere('jenis_baris', 'sewa_harian');
        $this->assertSame(12, $keluar->hari);
        $this->assertEquals(200 * 12 * 20.0, (float) $keluar->jumlah);
        $this->assertEquals(300 * 30 * 20.0, (float) $lines->firstWhere('jenis_baris', 'sewa_harian_sisa')->jumlah);
    }

    // ---- peralihan data lama

    public function test_movement_billed_by_the_old_whole_stay_formula_is_not_billed_again_and_its_kg_is_never_stored_kg(): void
    {
        $this->rate('Storage - KG Daily', 20);
        $cage = $this->cage('2026-08-20', 800);
        $out = StockMovement::create(['cage_id' => $cage->id, 'tipe' => 'OUT', 'dus' => 4, 'net_kg' => 300, 'tanggal' => '2026-09-10']);

        // baris LAMA: satu baris sepanjang masa simpan, periode_awal kosong
        $inv = Invoice::create(['customer_id' => $this->customer->id, 'metode' => 'lama', 'periode_awal' => '2026-08-20', 'periode_akhir' => '2026-09-10', 'subtotal' => 0, 'diskon' => 0, 'ppn' => 0, 'total' => 0, 'status' => 'terbit', 'ppn_auto' => false]);
        $lama = InvoiceLine::create(['invoice_id' => $inv->id, 'deskripsi' => 'lama', 'qty' => 300, 'satuan' => 'kg', 'tarif' => 20, 'jumlah' => 1, 'jenis_baris' => 'sewa_harian', 'cage_id' => $cage->id, 'stock_movement_id' => $out->id, 'ledger_key' => 'mv:'.$out->id.'|sewa_harian']);
        $out->update(['invoice_line_id' => $lama->id]);

        $agustus = $this->gen('2026-08-15')->first();
        $this->assertEquals(500 * 12 * 20.0, (float) $agustus->lines->firstWhere('jenis_baris', 'sewa_harian_sisa')->jumlah, 'Agustus: hanya 500 kg (300 kg sudah lunas oleh baris lama)');

        $september = $this->gen('2026-09-15')->first();
        $this->assertNull($september->lines->firstWhere('jenis_baris', 'sewa_harian'), 'movement lama tidak dibuatkan baris keluar lagi');
        $this->assertEquals(500 * 30 * 20.0, (float) $september->lines->firstWhere('jenis_baris', 'sewa_harian_sisa')->jumlah);
    }

    public function test_legacy_billed_movement_that_is_picked_but_not_yet_gated_out_is_not_billed_as_stored_kg(): void
    {
        // Kasus nyata production (A-0003): rumus lama menagih saat di-pick; belum gate-out.
        $this->rate('Storage - KG Daily', 20);
        $cage = $this->cage('2026-09-07', 180);
        $cage->update(['status' => CageStatus::PICKED]);
        $order = OutboundOrder::create(['customer_id' => $this->customer->id, 'tanggal' => '2026-09-22']);
        $line = OutboundLine::create(['outbound_id' => $order->id, 'product_id' => $this->product->id, 'qty_diminta' => 1, 'uom' => 'dus']);
        $pick = Pick::create(['outbound_id' => $order->id, 'outbound_line_id' => $line->id, 'cage_id' => $cage->id, 'dus_rencana' => 1, 'picked_at' => '2026-09-22 08:00:00']);
        $out = StockMovement::create(['cage_id' => $cage->id, 'tipe' => 'OUT', 'dus' => 1, 'net_kg' => 180, 'tanggal' => '2026-09-22', 'ref_type' => 'pick', 'ref_id' => $pick->id]);
        $inv = Invoice::create(['customer_id' => $this->customer->id, 'metode' => 'lama', 'periode_awal' => '2026-09-07', 'periode_akhir' => '2026-09-22', 'subtotal' => 0, 'diskon' => 0, 'ppn' => 0, 'total' => 0, 'status' => 'terbit', 'ppn_auto' => false]);
        $lama = InvoiceLine::create(['invoice_id' => $inv->id, 'deskripsi' => 'lama', 'qty' => 180, 'satuan' => 'kg', 'tarif' => 20, 'jumlah' => 1, 'jenis_baris' => 'sewa_harian', 'cage_id' => $cage->id, 'stock_movement_id' => $out->id, 'ledger_key' => 'mv:'.$out->id.'|sewa_harian']);
        $out->update(['invoice_line_id' => $lama->id]);

        $p = app(InvoiceGenerationService::class)->previewForCustomer($this->customer, Carbon::parse('2026-09-15'));

        $this->assertSame([], $p['lines'], '180 kg sudah ditagih rumus lama: tidak boleh muncul lagi sebagai simpan');
    }

    public function test_monthly_basis_legacy_cursor_is_respected(): void
    {
        $this->rate('Storage - Pallet', 150000);
        $cage = $this->cage('2026-08-20');
        $cage->update(['tgl_tertagih_sampai' => '2026-09-30']); // ditagih lama sampai akhir September

        $this->assertCount(0, $this->gen('2026-09-15'), 'tidak ada yang baru: sewa bulanan sudah ditagih s.d. 30 Sep');
    }

    // ---- pratinjau

    public function test_preview_shows_lines_and_totals_without_writing_anything(): void
    {
        $this->rate('Storage - Pallet', 150000);
        $this->cage('2026-10-01'); // Oktober BELUM berakhir -- pratinjau tetap boleh
        $service = app(InvoiceGenerationService::class);
        $cursor = Cage::first()->tgl_tertagih_sampai;

        $p = $service->previewForCustomer($this->customer, Carbon::parse('2026-10-03'));

        $this->assertNotEmpty($p['lines']);
        $this->assertStringContainsString('belum berakhir', (string) $p['blocked']);
        $this->assertEqualsWithDelta(array_sum(array_column($p['lines'], 'jumlah')), $p['subtotal'], 0.01);
        $this->assertSame(round($p['dpp'] * 0.12), $p['ppn']);
        $this->assertSame(round($p['subtotal'] + $p['ppn']), $p['total']);
        $this->assertSame(0, Invoice::count());
        $this->assertSame(0, InvoiceLine::count());
        $this->assertSame($cursor, Cage::first()->tgl_tertagih_sampai, 'pratinjau tidak memajukan kursor');
    }

    public function test_preview_for_a_closed_month_is_not_blocked_and_matches_what_generate_creates(): void
    {
        $this->rate('Storage - Pallet', 150000);
        $this->cage('2026-09-10');
        $service = app(InvoiceGenerationService::class);

        $p = $service->previewForCustomer($this->customer, Carbon::parse('2026-09-15'));
        $invoice = $this->gen('2026-09-15')->first();

        $this->assertNull($p['blocked']);
        $this->assertEqualsWithDelta((float) $invoice->subtotal, $p['subtotal'], 0.01);
        $this->assertEqualsWithDelta((float) $invoice->total, $p['total'], 1.0);
    }

    public function test_preview_reports_the_blocking_month_and_skips_the_plan(): void
    {
        $this->rate('Storage - Pallet', 150000);
        $this->cage('2026-08-10');

        $p = app(InvoiceGenerationService::class)->previewForCustomer($this->customer, Carbon::parse('2026-09-15'));

        $this->assertStringContainsString('Agustus 2026', (string) $p['blocked']);
        $this->assertSame([], $p['lines']);
    }

    public function test_default_month_is_the_previous_month(): void
    {
        $this->rate('Storage - Pallet', 150000);
        $this->cage('2026-09-10');

        $hasil = app(InvoiceGenerationService::class)->generateForCustomer($this->customer);

        $this->assertSame('2026-09-01', $hasil->first()->billing_month->toDateString());
    }

    public function test_nothing_to_bill_returns_empty_and_creates_nothing(): void
    {
        $this->rate('Storage - Pallet', 150000);
        DB::table('cages')->delete();

        $this->assertCount(0, $this->gen('2026-09-15'));
        $this->assertSame(0, Invoice::count());
    }
}
