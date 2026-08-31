<?php

namespace Tests\Feature;

use App\Filament\Pages\LaporanMovementLog;
use App\Models\Cage;
use App\Models\Customer;
use App\Models\InboundOrder;
use App\Models\Location;
use App\Models\PalletType;
use App\Models\Product;
use App\Models\StockMovement;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class LaporanMovementLogTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->actingAs(User::factory()->supervisor()->create());
    }

    protected function makeCageWithMovement(array $movementOverrides = []): array
    {
        $customer = Customer::create(['kode' => 'C'.rand(100000, 999999), 'nama' => 'PT Uji']);
        $product = Product::create(['customer_id' => $customer->id, 'kode' => 'SKU'.rand(100000, 999999), 'deskripsi' => 'Produk Uji', 'uom' => 'dus']);
        $pallet = PalletType::create(['nama' => 'Palet '.rand(100000, 999999), 'tare_kg' => 20]);
        $order = InboundOrder::create(['customer_id' => $customer->id, 'tanggal' => now()]);
        $location = Location::create(['kode' => 'LOC-'.rand(100000, 999999), 'chamber' => 'A']);

        $cage = Cage::create([
            'cage_id' => 'CG-'.rand(1000000, 9999999),
            'barcode' => 'CG-'.rand(1000000, 9999999),
            'inbound_id' => $order->id,
            'product_id' => $product->id,
            'customer_id' => $customer->id,
            'lot_no' => 'LOT-'.rand(100000, 999999),
            'jumlah_dus_awal' => 10,
            'jumlah_dus_sisa' => 10,
            'pallet_type_id' => $pallet->id,
            'gross_kg' => 120,
            'tare_kg' => 20,
            'net_kg' => 100,
            'location_id' => $location->id,
            'status' => 'STORED',
            'stock_status' => 'Normal',
            'tgl_masuk' => now(),
        ]);

        $movement = StockMovement::create(array_merge([
            'cage_id' => $cage->id,
            'tipe' => 'IN',
            'dus' => 10,
            'net_kg' => 100,
            'tanggal' => now(),
            'ref_type' => InboundOrder::class,
            'ref_id' => $order->id,
        ], $movementOverrides));

        return [$cage, $movement, $customer, $product, $order];
    }

    public function test_shows_in_and_out_movements(): void
    {
        [$cage] = $this->makeCageWithMovement();
        StockMovement::create([
            'cage_id' => $cage->id,
            'tipe' => 'OUT',
            'dus' => 5,
            'net_kg' => 50,
            'tanggal' => now(),
            'ref_type' => 'pick',
            'ref_id' => 1,
        ]);

        Livewire::test(LaporanMovementLog::class)
            ->assertSuccessful()
            ->assertCanSeeTableRecords(StockMovement::all());
    }

    /**
     * Review #1 D-4 (2026-08-31): referenceLabel() dulu "ramah" secara kata
     * ("Inbound Order #7") tapi angkanya masih ref_id mentah (PK database),
     * bukan nomor dokumen (IN-.../OUT-...) yang dipakai user di layar lain.
     */
    public function test_reference_label_resolves_to_document_number_not_raw_id(): void
    {
        [$cage, $movementIn, , $product, $order] = $this->makeCageWithMovement();
        $this->assertSame($order->no, $movementIn->referenceLabel());
        $this->assertStringStartsWith('IN-', $movementIn->referenceLabel());

        $outboundOrder = \App\Models\OutboundOrder::create([
            'customer_id' => $order->customer_id, 'tanggal' => now(),
            'tujuan' => 'Uji', 'no_kendaraan' => 'B 1 UJI', 'status' => 'proses',
        ]);
        $outboundLine = \App\Models\OutboundLine::create([
            'outbound_id' => $outboundOrder->id, 'product_id' => $product->id, 'qty_diminta' => 1, 'uom' => 'dus',
        ]);
        $pick = \App\Models\Pick::create([
            'outbound_id' => $outboundOrder->id, 'outbound_line_id' => $outboundLine->id, 'cage_id' => $cage->id,
            'dus_rencana' => 1,
        ]);

        $movementOut = StockMovement::create([
            'cage_id' => $movementIn->cage_id,
            'tipe' => 'OUT',
            'dus' => 1,
            'net_kg' => 10,
            'tanggal' => now(),
            'ref_type' => 'pick',
            'ref_id' => $pick->id,
        ]);
        $this->assertSame($outboundOrder->no, $movementOut->referenceLabel());
        $this->assertStringStartsWith('OUT-', $movementOut->referenceLabel());
    }

    public function test_reference_label_falls_back_to_raw_id_when_referenced_row_is_gone(): void
    {
        $movementOut = StockMovement::create([
            'cage_id' => $this->makeCageWithMovement()[0]->id,
            'tipe' => 'OUT',
            'dus' => 1,
            'net_kg' => 10,
            'tanggal' => now(),
            'ref_type' => 'pick',
            'ref_id' => 999999,
        ]);
        $this->assertSame('Pick #999999', $movementOut->referenceLabel());
    }

    public function test_customer_filter_narrows_results(): void
    {
        [$cageA, $movementA, $customerA] = $this->makeCageWithMovement();
        [$cageB, $movementB] = $this->makeCageWithMovement();

        Livewire::test(LaporanMovementLog::class)
            ->filterTable('customer', $customerA->id)
            ->assertCanSeeTableRecords([$movementA])
            ->assertCanNotSeeTableRecords([$movementB]);
    }

    public function test_tipe_filter_narrows_results(): void
    {
        [$cage, $movementIn] = $this->makeCageWithMovement();
        $movementOut = StockMovement::create([
            'cage_id' => $cage->id,
            'tipe' => 'OUT',
            'dus' => 1,
            'net_kg' => 10,
            'tanggal' => now(),
            'ref_type' => 'pick',
            'ref_id' => 1,
        ]);

        Livewire::test(LaporanMovementLog::class)
            ->filterTable('tipe', 'OUT')
            ->assertCanSeeTableRecords([$movementOut])
            ->assertCanNotSeeTableRecords([$movementIn]);
    }

    public function test_export_pdf_action_returns_valid_pdf(): void
    {
        $this->makeCageWithMovement();

        $response = Livewire::test(LaporanMovementLog::class)->callTableAction('exportPdf');

        $response->assertSuccessful();
    }

    public function test_export_excel_job_actually_completes(): void
    {
        config(['queue.default' => 'database']);

        $this->makeCageWithMovement();

        Livewire::test(LaporanMovementLog::class)
            ->callTableAction('export', data: ['format' => 'xlsx'])
            ->assertHasNoTableActionErrors();

        $this->artisan('queue:work', [
            '--queue' => 'default',
            '--stop-when-empty' => true,
            '--tries' => 1,
        ])->run();

        $export = \DB::table('exports')->latest('id')->first();
        $this->assertNotNull($export->completed_at);
        $this->assertSame($export->total_rows, $export->successful_rows);
        $this->assertDatabaseCount('failed_jobs', 0);
    }
}
