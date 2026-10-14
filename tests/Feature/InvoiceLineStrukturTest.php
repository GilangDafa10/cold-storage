<?php

namespace Tests\Feature;

use App\CageStatus;
use App\Filament\Exports\InvoiceLineExporter;
use App\Filament\Resources\InvoiceResource\Pages\EditInvoice;
use App\Filament\Resources\InvoiceResource\RelationManagers\LinesRelationManager;
use App\Models\Cage;
use App\Models\CageAsset;
use App\Models\Customer;
use App\Models\InboundOrder;
use App\Models\Invoice;
use App\Models\InvoiceLine;
use App\Models\Location;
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
use Filament\Actions\Exports\Models\Export;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Billing C2 (spek 9.6): baris invoice terstruktur (kolom aditif nullable).
 */
class InvoiceLineStrukturTest extends TestCase
{
    use RefreshDatabase;

    private Customer $customer;

    private Product $product;

    protected function setUp(): void
    {
        parent::setUp();

        $this->actingAs(User::factory()->supervisor()->create());
        $this->customer = Customer::create(['kode' => 'CUST1', 'nama' => 'PT Uji']);
        $this->product = Product::create(['customer_id' => $this->customer->id, 'kode' => 'HQ 45', 'deskripsi' => 'x', 'uom' => 'dus']);
    }

    private function cage(): Cage
    {
        $pallet = PalletType::create(['nama' => 'P', 'tare_kg' => 20]);
        $asset = CageAsset::create(['kode' => 'A-0001', 'barcode' => 'A-0001', 'pallet_type_id' => $pallet->id]);
        $order = InboundOrder::create(['customer_id' => $this->customer->id, 'tanggal' => '2026-05-05']);
        $loc = Location::create(['kode' => '4K-L1', 'chamber' => '4K', 'level' => '1']);

        return Cage::create([
            'cage_asset_id' => $asset->id, 'inbound_id' => $order->id, 'product_id' => $this->product->id, 'customer_id' => $this->customer->id,
            'jumlah_dus_awal' => 20, 'jumlah_dus_sisa' => 20, 'pallet_type_id' => $pallet->id, 'gross_kg' => 420, 'tare_kg' => 20, 'net_kg' => 400,
            'lot_no' => 'L', 'status' => CageStatus::STORED, 'stock_status' => 'Normal', 'tgl_masuk' => '2026-05-05',
            'location_id' => $loc->id, 'nomor_code' => '5/5/2026.HQ 45.A-0001.4K.20',
        ]);
    }

    private function rate(string $type, float $tarif): void
    {
        RateCard::create([
            'customer_id' => $this->customer->id, 'product_id' => null, 'pricing_type_id' => PricingType::where('nama', $type)->value('id'),
            'tarif' => $tarif, 'minimum' => 0,
        ]);
    }

    private function generate(string $asOf): Collection
    {
        return app(InvoiceGenerationService::class)->generateForCustomer($this->customer, Carbon::parse($asOf), strict: false);
    }

    public function test_monthly_lines_carry_structured_columns(): void
    {
        $cage = $this->cage();
        $this->rate('Storage - Pallet', 150000);

        $lines = $this->generate('2026-06-15')->first()->lines()->orderBy('id')->get();

        $this->assertCount(2, $lines);
        [$bulan, $sisa] = [$lines[0]->fresh(), $lines[1]->fresh()];

        $this->assertSame('sewa_bulan_penuh', $bulan->jenis_baris);
        $this->assertSame('sewa_sisa_hari', $sisa->jenis_baris);
        $this->assertSame(26, $sisa->hari);
        foreach ([$bulan, $sisa] as $l) {
            $this->assertSame($cage->id, $l->cage_id);
            $this->assertSame('A-0001', $l->pallet_no);
            $this->assertSame('HQ 45', $l->tipe);
            $this->assertSame('4K-L1', $l->lokasi);
            $this->assertSame('dus', $l->uom);
            $this->assertSame('5/5/2026.HQ 45.A-0001.4K.20', $l->code);
            $this->assertSame('period_based', $l->basis);
            $this->assertSame('Storage - Pallet', $l->pricingType->nama);
            $this->assertFalse($l->manual);
        }
        $this->assertSame('2026-05-05', $bulan->periode_awal->toDateString());
        $this->assertSame('2026-06-04', $bulan->periode_akhir->toDateString());
        $this->assertSame('2026-06-05', $sisa->periode_awal->toDateString());
        $this->assertSame('2026-06-30', $sisa->periode_akhir->toDateString());
        $this->assertInvoicePeriodInTable($bulan->invoice, $bulan, '05/05/2026', '04/06/2026');
        $this->assertInvoicePeriodInTable($sisa->invoice, $sisa, '05/06/2026', '30/06/2026');
    }

    public function test_numbers_are_unchanged_by_the_structured_columns(): void
    {
        $this->cage();
        $this->rate('Storage - Pallet', 150000);

        $invoice = $this->generate('2026-06-15')->first();

        $this->assertEqualsWithDelta(150000 + round(150000 / 30 * 26, 2), (float) $invoice->subtotal, 0.01);
    }

    public function test_daily_line_carries_movement_reference_kg_days_and_movement_id(): void
    {
        $cage = $this->cage();
        $this->rate('Storage - KG Daily', 100);
        $order = OutboundOrder::create(['customer_id' => $this->customer->id, 'tanggal' => '2026-05-20']);
        $pick = Pick::create([
            'outbound_id' => $order->id,
            'outbound_line_id' => OutboundLine::create(['outbound_id' => $order->id, 'product_id' => $this->product->id, 'qty_diminta' => 5, 'uom' => 'dus'])->id,
            'cage_id' => $cage->id, 'dus_rencana' => 5,
            'picked_at' => '2026-05-20 08:00:00', 'gateout_at' => '2026-05-20 10:00:00', // keluar = tanggal GATE-OUT
        ]);
        $movement = StockMovement::create(['cage_id' => $cage->id, 'tipe' => 'OUT', 'dus' => 5, 'net_kg' => 100, 'tanggal' => '2026-05-20', 'ref_type' => 'pick', 'ref_id' => $pick->id]);

        $line = $this->generate('2026-06-03')->first()->lines()->firstOrFail();

        $this->assertSame('sewa_harian', $line->jenis_baris);
        $this->assertSame($movement->id, $line->stock_movement_id);
        $this->assertSame($order->no, $line->referensi);
        $this->assertSame('2026-05-20', $line->tanggal->toDateString());
        $this->assertEquals(100.0, (float) $line->kg);
        $this->assertSame(16, $line->hari, 'masuk 5 Mei, keluar 20 Mei = 16 hari inklusif (KB1)');
        $this->assertSame('per_event_per_day', $line->basis);
    }

    public function test_manual_line_is_marked_and_source_cage_prefers_cage_id(): void
    {
        $cage = $this->cage();
        $this->rate('Storage - Pallet', 150000);
        $invoice = $this->generate('2026-06-15')->first();

        Livewire::test(LinesRelationManager::class, ['ownerRecord' => $invoice, 'pageClass' => EditInvoice::class])
            ->callTableAction('create', data: ['deskripsi' => 'Biaya lain', 'qty' => 1, 'satuan' => 'item', 'tarif' => 5000, 'jumlah' => 5000])
            ->assertHasNoTableActionErrors();

        $manual = $invoice->lines()->where('deskripsi', 'Biaya lain')->firstOrFail();
        $this->assertTrue($manual->manual);
        $this->assertNull($manual->cage_id);
        $this->assertNull($manual->sourceCage());
        $this->assertNull($manual->periode_awal);
        $this->assertNull($manual->periode_akhir);

        $auto = $invoice->lines()->where('manual', false)->first();
        $auto->billingPeriod?->delete(); // tanpa billing_period pun tetap ketemu lewat cage_id
        $this->assertSame($cage->id, $auto->fresh()->sourceCage()?->id);
    }

    public function test_new_daily_storage_periods_are_persisted_and_displayed_using_gateout_date(): void
    {
        $this->travelTo(Carbon::parse('2026-06-03 12:00:00'));
        $cage = $this->cage();
        $this->rate('Storage - KG Daily', 100);
        StockMovement::create(['cage_id' => $cage->id, 'tipe' => 'IN', 'dus' => 20, 'net_kg' => 400, 'tanggal' => '2026-05-05']);
        $order = OutboundOrder::create(['customer_id' => $this->customer->id, 'tanggal' => '2026-05-18']);
        $pick = Pick::create([
            'outbound_id' => $order->id,
            'outbound_line_id' => OutboundLine::create(['outbound_id' => $order->id, 'product_id' => $this->product->id, 'qty_diminta' => 5, 'uom' => 'dus'])->id,
            'cage_id' => $cage->id, 'dus_rencana' => 5,
            'picked_at' => '2026-05-18 08:00:00', 'gateout_at' => '2026-05-20 10:00:00',
        ]);
        $movement = StockMovement::create(['cage_id' => $cage->id, 'tipe' => 'OUT', 'dus' => 5, 'net_kg' => 100, 'tanggal' => '2026-05-18', 'ref_type' => 'pick', 'ref_id' => $pick->id]);
        $cage->update(['jumlah_dus_sisa' => 15, 'net_kg' => 300, 'gross_kg' => 320, 'status' => CageStatus::PARTIAL]);

        $invoice = app(InvoiceGenerationService::class)->generateForCustomer($this->customer, Carbon::parse('2026-05-01'))->sole();
        $this->assertSame(2, $invoice->lines()->count());
        $exit = $invoice->lines()->where('jenis_baris', 'sewa_harian')->firstOrFail()->fresh();
        $remaining = $invoice->lines()->where('jenis_baris', 'sewa_harian_sisa')->firstOrFail()->fresh();

        $this->assertSame('2026-05-05', $exit->periode_awal->toDateString());
        $this->assertSame('2026-05-20', $exit->periode_akhir->toDateString());
        $this->assertSame($movement->id, $exit->stock_movement_id);
        $this->assertSame(16, $exit->hari);
        $this->assertEquals(160000, (float) $exit->jumlah);
        $this->assertSame('2026-05-05', $remaining->periode_awal->toDateString());
        $this->assertSame('2026-05-31', $remaining->periode_akhir->toDateString());
        $this->assertSame(27, $remaining->hari);
        $this->assertEquals(300, (float) $remaining->kg);
        $this->assertEquals(810000, (float) $remaining->jumlah);
        $this->assertInvoicePeriodInTable($invoice, $exit, '05/05/2026', '20/05/2026');
        $this->assertInvoicePeriodInTable($invoice, $remaining, '05/05/2026', '31/05/2026');
    }

    public function test_new_daily_storage_period_respects_the_next_calendar_month(): void
    {
        $this->travelTo(Carbon::parse('2026-07-03 12:00:00'));
        $this->cage();
        $this->rate('Storage - KG Daily', 100);
        $service = app(InvoiceGenerationService::class);
        $service->generateForCustomer($this->customer, Carbon::parse('2026-05-01'));

        $invoice = $service->generateForCustomer($this->customer, Carbon::parse('2026-06-01'))->sole();
        $line = $invoice->lines()->sole()->fresh();

        $this->assertSame('sewa_harian_sisa', $line->jenis_baris);
        $this->assertSame('2026-06-01', $line->periode_awal->toDateString());
        $this->assertSame('2026-06-30', $line->periode_akhir->toDateString());
        $this->assertSame(30, $line->hari);
        $this->assertEquals(1200000, (float) $line->jumlah);
        $this->assertInvoicePeriodInTable($invoice, $line, '01/06/2026', '30/06/2026');
    }

    private function assertInvoicePeriodInTable(Invoice $invoice, InvoiceLine $line, string $start, string $end): void
    {
        Livewire::test(LinesRelationManager::class, ['ownerRecord' => $invoice, 'pageClass' => EditInvoice::class])
            ->assertCanSeeTableRecords([$line])
            ->assertTableColumnVisible('periode_awal')
            ->assertTableColumnVisible('periode_akhir')
            ->assertTableColumnFormattedStateSet('periode_awal', $start, $line)
            ->assertTableColumnFormattedStateSet('periode_akhir', $end, $line)
            ->assertSee($start)
            ->assertSee($end);
    }

    public function test_export_has_the_14_columns_and_values(): void
    {
        $cage = $this->cage();
        $this->rate('Storage - Pallet', 150000);
        $line = $this->generate('2026-06-15')->first()->lines()->orderBy('id')->first();

        $this->assertCount(14, InvoiceLineExporter::getColumns());

        $export = Export::create(['file_disk' => 'local', 'file_name' => 't.xlsx', 'exporter' => InvoiceLineExporter::class, 'total_rows' => 1, 'user_id' => auth()->id()]);
        $map = collect(InvoiceLineExporter::getColumns())->mapWithKeys(fn ($c) => [$c->getName() => $c->getLabel()])->all();
        $row = (new InvoiceLineExporter($export, $map, []))($line->load('pricingType'));

        $this->assertSame([$row[0] === '06/06/2026' ? $row[0] : $row[0], null, 'A-0001', 'HQ 45', '4K-L1', 'dus'], [$row[0], $row[1], $row[2], $row[3], $row[4], $row[5]]);
        $this->assertSame('Storage - Pallet', $row[8]);
        $this->assertSame('Month', $row[9]);
        $this->assertEquals(150000.0, $row[13]);
        $this->assertSame($cage->id, $line->cage_id);
    }

    public function test_relation_manager_has_export_action_available_for_any_status(): void
    {
        $this->cage();
        $this->rate('Storage - Pallet', 150000);
        $invoice = $this->generate('2026-06-15')->first();
        $invoice->update(['status' => 'terbit']);

        Livewire::test(LinesRelationManager::class, ['ownerRecord' => $invoice->fresh(), 'pageClass' => EditInvoice::class])
            ->assertTableActionVisible('exportExcel');
    }

    public function test_backfill_migration_traces_old_lines_and_marks_untraceable_as_manual(): void
    {
        $cage = $this->cage();
        $this->rate('Storage - Pallet', 150000);
        $invoice = $this->generate('2026-06-15')->first();
        $manual = InvoiceLine::create(['invoice_id' => $invoice->id, 'deskripsi' => 'Manual lama', 'qty' => 1, 'satuan' => 'item', 'tarif' => 1, 'jumlah' => 1]);

        // kembali ke kondisi "sebelum C2": kolom terstruktur dikosongkan
        DB::table('invoice_lines')->update([
            'cage_id' => null, 'pallet_no' => null, 'tipe' => null, 'jenis_baris' => null, 'manual' => false,
            'lokasi' => null, 'uom' => null, 'code' => null, 'kg' => null, 'tanggal' => null, 'periode_awal' => null, 'periode_akhir' => null,
        ]);

        $migration = require database_path('migrations/2026_09_25_010000_add_structured_columns_to_invoice_lines_table.php');
        $ref = new \ReflectionMethod($migration, 'backfill');
        $ref->setAccessible(true);
        $ref->invoke($migration);

        $bulan = $invoice->lines()->orderBy('id')->first();
        $this->assertSame($cage->id, $bulan->cage_id);
        $this->assertSame('sewa_bulan_penuh', $bulan->jenis_baris);
        $this->assertSame('A-0001', $bulan->pallet_no);
        $this->assertFalse($bulan->manual);

        $this->assertTrue($manual->fresh()->manual);
        $this->assertSame('manual', $manual->fresh()->jenis_baris);
    }
}
