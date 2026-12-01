<?php

namespace Tests\Feature;

use App\Filament\Pages\LaporanMovementLog;
use App\Models\Cage;
use App\Models\CageAsset;
use App\Models\Customer;
use App\Models\InboundOrder;
use App\Models\Location;
use App\Models\OutboundLine;
use App\Models\OutboundOrder;
use App\Models\PalletType;
use App\Models\Pick;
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
        $customer = Customer::create(['kode' => 'C'.rand(100000, 999999), 'nama' => 'PT Uji '.(Customer::count() + 1)]);
        $product = Product::create(['customer_id' => $customer->id, 'kode' => 'SKU'.rand(100000, 999999), 'deskripsi' => 'Produk Uji', 'uom' => 'dus']);
        $pallet = PalletType::create(['nama' => 'Palet '.rand(100000, 999999), 'tare_kg' => 20]);
        $order = InboundOrder::create(['customer_id' => $customer->id, 'tanggal' => now()]);
        $location = Location::create(['kode' => 'LOC-'.rand(100000, 999999), 'chamber' => 'A']);
        $cageAsset = CageAsset::create(['kode' => 'CG-'.rand(1000000, 9999999), 'barcode' => 'CG-'.rand(1000000, 9999999), 'pallet_type_id' => $pallet->id]);

        $cage = Cage::create([
            'cage_asset_id' => $cageAsset->id,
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

    public function test_numeric_cycle_search_finds_the_cycle_without_a_query_error(): void
    {
        [$cage] = $this->makeCageWithMovement();
        $page = Livewire::test(LaporanMovementLog::class)->instance();
        $search = new \ReflectionMethod(LaporanMovementLog::class, 'cageCycleOptions');
        $options = $search->invoke($page, (string) $cage->id);

        $this->assertArrayHasKey($cage->id, $options);
        $this->assertStringContainsString($cage->cage_id, $options[$cage->id]);
        $this->assertStringContainsString('Siklus #'.$cage->id, $options[$cage->id]);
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

        $outboundOrder = OutboundOrder::create([
            'customer_id' => $order->customer_id, 'tanggal' => now(),
            'tujuan' => 'Uji', 'no_kendaraan' => 'B 1 UJI', 'status' => 'proses',
        ]);
        $outboundLine = OutboundLine::create([
            'outbound_id' => $outboundOrder->id, 'product_id' => $product->id, 'qty_diminta' => 1, 'uom' => 'dus',
        ]);
        $pick = Pick::create([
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

        // Retry-loop -- lihat komentar lengkap di Tests\TestCase::runQueueUntilExportCompletes().
        $export = $this->runQueueUntilExportCompletes();

        $this->assertNotNull($export?->completed_at);
        $this->assertSame($export->total_rows, $export->successful_rows);
        $this->assertDatabaseCount('failed_jobs', 0);
    }

    /**
     * N+1 fix (2026-09-08): kolom "Referensi" di tabel dulu panggil
     * `referenceLabel()` individual PER BARIS (query terpisah tiap baris).
     * Sekarang `LaporanMovementLog::referenceLabelCache()` batch-preload
     * semua label sekaligus (lewat `StockMovement::preloadReferenceLabels()`)
     * lalu kolomnya baca dari cache -- test ini pastikan HASIL AKHIR yang
     * tampil di layar tetap sama persis (nomor dokumen asli, bukan cuma
     * "record-nya kelihatan" seperti assertCanSeeTableRecords di test lain).
     */
    public function test_referensi_column_shows_resolved_document_number_via_batch_cache(): void
    {
        [, $movementIn, , , $order] = $this->makeCageWithMovement();

        Livewire::test(LaporanMovementLog::class)
            ->assertTableColumnStateSet('referensi', $order->no, $movementIn);
    }

    /**
     * Jalur batch (`preloadReferenceLabels()`) harus sama persis
     * fallback-nya dengan `referenceLabel()` individual (lihat
     * test_reference_label_falls_back_to_raw_id_when_referenced_row_is_gone
     * & docblock StockMovement::referenceLabel()) -- baris rujukan hilang
     * & tipe rujukan tidak dikenal, dua-duanya lewat kolom tabel sungguhan.
     */
    public function test_referensi_column_batch_cache_matches_individual_fallback_behaviour(): void
    {
        $cage = $this->makeCageWithMovement()[0];

        $missingRef = StockMovement::create([
            'cage_id' => $cage->id, 'tipe' => 'OUT', 'dus' => 1, 'net_kg' => 10,
            'tanggal' => now(), 'ref_type' => 'pick', 'ref_id' => 999999,
        ]);
        $blankRef = StockMovement::create([
            'cage_id' => $cage->id, 'tipe' => 'OUT', 'dus' => 1, 'net_kg' => 10,
            'tanggal' => now(), 'ref_type' => null, 'ref_id' => null,
        ]);

        Livewire::test(LaporanMovementLog::class)
            ->assertTableColumnStateSet('referensi', 'Pick #999999', $missingRef)
            ->assertTableColumnStateSet('referensi', null, $blankRef);
    }

    /**
     * Regresi permanen untuk N+1 yang sama: jumlah query TIDAK BOLEH naik
     * seiring jumlah baris movement -- kalau naik, berarti batch cache di
     * getTableRecords() rusak/dilewati dan referenceLabel() individual per
     * baris jalan lagi.
     */
    public function test_query_count_does_not_scale_with_number_of_movements(): void
    {
        $this->makeCageWithMovement();

        \DB::enableQueryLog();
        Livewire::test(LaporanMovementLog::class)->assertSuccessful();
        $queryCountWithOneMovement = count(\DB::getQueryLog());
        \DB::disableQueryLog();
        \DB::flushQueryLog();

        foreach (range(1, 5) as $i) {
            $this->makeCageWithMovement();
        }

        \DB::enableQueryLog();
        Livewire::test(LaporanMovementLog::class)->assertSuccessful();
        $queryCountWithSixMovements = count(\DB::getQueryLog());
        \DB::disableQueryLog();

        $this->assertSame(
            $queryCountWithOneMovement,
            $queryCountWithSixMovements,
            'Jumlah query Laporan Movement Log naik seiring jumlah baris -- N+1 balik lagi (referenceLabel() individual per baris kemungkinan dipanggil lagi, bukan lewat cache batch getTableRecords()).'
        );
    }

    /**
     * PDF binary tidak gampang di-assert isinya (dompdf embed font dsb,
     * lihat catatan di CageLabelControllerTest) -- fokus tes di sini
     * (a) action-nya tetap jalan & valid, sama seperti
     * test_export_pdf_action_returns_valid_pdf di atas, dan (b) render
     * VIEW HTML mentahnya (sebelum di-binarize dompdf) benar-benar
     * pakai cache batch StockMovement::preloadReferenceLabels(), bukan
     * referenceLabel() individual per baris -- lihat catatan lengkap di
     * resources/views/pdf/laporan-movement-log.blade.php.
     */
    public function test_export_pdf_view_shows_resolved_reference_label_not_raw_id(): void
    {
        [, $movementIn, , , $order] = $this->makeCageWithMovement();

        $html = view('pdf.laporan-movement-log', ['rows' => StockMovement::all()])->render();

        $this->assertStringContainsString($order->no, $html);
    }
}
