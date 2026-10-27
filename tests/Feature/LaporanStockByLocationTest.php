<?php

namespace Tests\Feature;

use App\CageStatus;
use App\Filament\Exports\CageExporter;
use App\Filament\Pages\LaporanStockByLocation;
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
use App\Models\User;
use Filament\Actions\Exports\Models\Export;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class LaporanStockByLocationTest extends TestCase
{
    use RefreshDatabase;

    protected function makeCage(array $overrides = []): Cage
    {
        $customer = $overrides['customer'] ?? ($overrides['product']->customer ?? null)
            ?? Customer::create(['kode' => 'C'.rand(1000, 9999), 'nama' => 'PT Uji '.(Customer::count() + 1)]);
        $product = $overrides['product'] ?? Product::create(['customer_id' => $customer->id, 'kode' => 'SKU1', 'deskripsi' => 'Produk Uji', 'uom' => 'dus']);
        $pallet = PalletType::create(['nama' => 'Palet '.rand(1000, 9999), 'tare_kg' => 20]);
        $order = InboundOrder::create(['customer_id' => $customer->id, 'tanggal' => now(), 'asn_no' => 'ASN-001']);
        $location = array_key_exists('location', $overrides)
            ? $overrides['location']
            : Location::create(['kode' => 'LOC-'.rand(1000, 9999), 'chamber' => 'A']);

        unset($overrides['customer'], $overrides['product'], $overrides['location']);

        $kode = 'CG-'.rand(100000, 999999);
        $cageAsset = CageAsset::create(['kode' => $kode, 'barcode' => $kode, 'pallet_type_id' => $pallet->id]);

        $defaults = [
            'cage_asset_id' => $cageAsset->id,
            'inbound_id' => $order->id,
            'product_id' => $product->id,
            'customer_id' => $customer->id,
            'jumlah_dus_awal' => 10,
            'jumlah_dus_sisa' => 10,
            'pallet_type_id' => $pallet->id,
            'gross_kg' => 220,
            'tare_kg' => 20,
            'net_kg' => 200,
            'lot_no' => 'LOT1',
            'status' => CageStatus::STORED,
            'stock_status' => 'Normal',
            'tgl_masuk' => now()->subDays(5)->toDateString(),
            'location_id' => $location?->id,
        ];

        return Cage::create(array_merge($defaults, $overrides));
    }

    protected function setUp(): void
    {
        parent::setUp();

        $this->actingAs(User::factory()->create());
    }

    public function test_only_stored_partial_picked_cages_appear_not_pending_or_out(): void
    {
        $stored = $this->makeCage(['status' => CageStatus::STORED]);
        $partial = $this->makeCage(['status' => CageStatus::PARTIAL]);
        $picked = $this->makeCage(['status' => CageStatus::PICKED]);
        $pending = $this->makeCage(['status' => CageStatus::PENDING, 'location_id' => null]);
        $out = $this->makeCage(['status' => CageStatus::OUT]);

        Livewire::test(LaporanStockByLocation::class)
            ->assertCanSeeTableRecords([$stored, $partial, $picked])
            ->assertCanNotSeeTableRecords([$pending, $out]);
    }

    /**
     * Review #1 D-1 (2026-08-31): kolom ini dulu narik dari palletType.nama
     * ("Pallet Kayu Standar") -- salah sumber, prd.md §8.1 minta angka
     * standar dus/palet dari master produk.
     */
    public function test_pallet_denomination_column_reads_from_product_not_pallet_type(): void
    {
        $customer = Customer::create(['kode' => 'C1', 'nama' => 'PT Uji']);
        $product = Product::create([
            'customer_id' => $customer->id, 'kode' => 'SKU1', 'deskripsi' => 'Produk Uji',
            'uom' => 'dus', 'pallet_denomination' => 48,
        ]);
        $cage = $this->makeCage(['product' => $product]);

        Livewire::test(LaporanStockByLocation::class)
            ->assertTableColumnStateSet('product.pallet_denomination', 48, $cage);
    }

    public function test_unreserved_balance_is_distinct_from_auto_pick_eligibility_for_hold_stock(): void
    {
        $held = $this->makeCage(['stock_status' => 'Hold', 'jumlah_dus_sisa' => 7]);

        Livewire::test(LaporanStockByLocation::class)
            ->assertTableColumnStateSet('unreserved_dus', 7, $held)
            ->assertTableColumnStateSet('auto_pickable_dus', 0, $held);
    }

    protected function allocate(Cage $cage, int $dusRencana, ?string $pickedAt = null): Pick
    {
        $order = OutboundOrder::create(['customer_id' => $cage->customer_id, 'tanggal' => now(), 'status' => 'proses']);
        $line = OutboundLine::create(['outbound_id' => $order->id, 'product_id' => $cage->product_id, 'qty_diminta' => $dusRencana, 'uom' => 'dus']);

        return Pick::create([
            'outbound_id' => $order->id, 'outbound_line_id' => $line->id, 'cage_id' => $cage->id,
            'dus_rencana' => $dusRencana, 'picked_at' => $pickedAt,
        ]);
    }

    public function test_qty_available_subtracts_dus_allocated_to_unscanned_pick_lists(): void
    {
        $cage = $this->makeCage(['jumlah_dus_sisa' => 12]);
        $this->allocate($cage, 5);
        $this->allocate($cage, 3);

        Livewire::test(LaporanStockByLocation::class)
            ->assertTableColumnStateSet('jumlah_dus_sisa', 12, $cage)
            ->assertTableColumnStateSet('unreserved_dus', 4, $cage);
    }

    public function test_qty_available_does_not_subtract_already_scanned_picks_again(): void
    {
        // Pick yang sudah discan sudah menurunkan jumlah_dus_sisa (PartialPickService).
        $cage = $this->makeCage(['jumlah_dus_sisa' => 12]);
        $this->allocate($cage, 18, now()->toDateTimeString());

        Livewire::test(LaporanStockByLocation::class)
            ->assertTableColumnStateSet('unreserved_dus', 12, $cage);
    }

    public function test_qty_available_is_zero_not_negative_when_over_allocated(): void
    {
        $cage = $this->makeCage(['jumlah_dus_sisa' => 5]);
        $this->allocate($cage, 4);
        $this->allocate($cage, 4);

        Livewire::test(LaporanStockByLocation::class)
            ->assertTableColumnStateSet('unreserved_dus', 0, $cage);
        $this->assertSame(0, $cage->fresh()->qty_available);
    }

    public function test_qty_available_stays_zero_for_hold_stock_even_without_allocation(): void
    {
        $cage = $this->makeCage(['stock_status' => 'Damaged', 'jumlah_dus_sisa' => 9]);

        $this->assertSame(0, $cage->qty_available);
    }

    public function test_pdf_view_uses_same_qty_available_as_screen(): void
    {
        $cage = $this->makeCage(['jumlah_dus_sisa' => 12]);
        $this->allocate($cage, 5);

        $rows = LaporanStockByLocation::reportQuery()->get();
        $html = view('pdf.laporan-stock-by-location', ['rows' => $rows])->render();

        $this->assertStringContainsString('>7</td>', $html);
    }

    public function test_excel_exporter_uses_same_qty_available(): void
    {
        $cage = $this->makeCage(['jumlah_dus_sisa' => 12]);
        $this->allocate($cage, 5);

        $export = Export::create([
            'file_disk' => 'local', 'file_name' => 't.xlsx', 'exporter' => CageExporter::class,
            'total_rows' => 1, 'user_id' => auth()->id(),
        ]);
        $exporter = new CageExporter($export, ['unreserved_dus' => 'Bebas Reservasi (dus)'], []);

        $this->assertEquals([7], $exporter($cage->fresh()));
    }

    public function test_customer_filter_narrows_results(): void
    {
        $customerA = Customer::create(['kode' => 'CA', 'nama' => 'Customer A']);
        $customerB = Customer::create(['kode' => 'CB', 'nama' => 'Customer B']);

        $cageA = $this->makeCage(['customer' => $customerA]);
        $cageB = $this->makeCage(['customer' => $customerB]);

        Livewire::test(LaporanStockByLocation::class)
            ->filterTable('customer_id', $customerA->id)
            ->assertCanSeeTableRecords([$cageA])
            ->assertCanNotSeeTableRecords([$cageB]);
    }

    public function test_export_pdf_action_returns_valid_pdf(): void
    {
        $this->makeCage();

        $response = Livewire::test(LaporanStockByLocation::class)
            ->callTableAction('exportPdf');

        $response->assertSuccessful();
    }

    public function test_export_excel_action_runs_without_error(): void
    {
        $this->makeCage();

        Livewire::test(LaporanStockByLocation::class)
            ->callTableAction('export', data: ['format' => 'xlsx'])
            ->assertHasNoTableActionErrors();
    }

    /**
     * Regresi test-dev-a.md #12. Dua lapis masking yang bikin bug ini lolos
     * dari semua test sebelumnya:
     *  1. `assertHasNoTableActionErrors()` di test atas cuma memastikan
     *     Livewire tidak lempar error saat men-*dispatch* job export --
     *     Filament menjalankannya lewat `Bus::batch()`, yang menangkap
     *     exception PER JOB dan tidak melemparnya balik ke pemanggil.
     *  2. `phpunit.xml` set `QUEUE_CONNECTION=sync`, dan
     *     `Filament\Actions\Exports\Jobs\ExportCompletion::handle()`
     *     punya CABANG KODE BERBEDA tergantung itu: kalau sync, notifikasi
     *     cuma di-flash (`->send()`, tidak pernah tersentuh tabel
     *     `notifications`); kalau BUKAN sync (production pakai
     *     `database`), baru lewat `->sendToDatabase()` yang butuh tabel itu.
     *     Makanya harus dipaksa `queue.default=database` + jalankan
     *     `queue:work` manual di sini supaya benar-benar menembus code path
     *     yang sama seperti production.
     */
    public function test_export_excel_job_actually_completes_and_notifies_user(): void
    {
        config(['queue.default' => 'database']);

        $this->makeCage();

        $user = $this->app['auth']->user();

        Livewire::test(LaporanStockByLocation::class)
            ->callTableAction('export', data: ['format' => 'xlsx']);

        // Retry-loop -- lihat komentar lengkap di Tests\TestCase::runQueueUntilExportCompletes().
        $export = $this->runQueueUntilExportCompletes();

        $this->assertNotNull($export);
        $this->assertNotNull($export->completed_at, 'Export job tidak selesai (completed_at null) -- kemungkinan job gagal diam-diam.');
        $this->assertSame($export->total_rows, $export->successful_rows, 'Ada baris yang gagal diproses.');
        $this->assertDatabaseCount('failed_jobs', 0);

        $this->assertDatabaseHas('notifications', ['notifiable_id' => $user->id]);
    }
}
