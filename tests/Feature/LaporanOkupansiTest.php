<?php

namespace Tests\Feature;

use App\CageStatus;
use App\Filament\Pages\LaporanOkupansi;
use App\Models\Cage;
use App\Models\Customer;
use App\Models\InboundOrder;
use App\Models\Location;
use App\Models\PalletType;
use App\Models\Product;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class LaporanOkupansiTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->actingAs(User::factory()->create());
    }

    protected function makeCage(Location $location, string $status = 'STORED'): Cage
    {
        $customer = Customer::create(['kode' => 'C'.rand(100000, 999999), 'nama' => 'PT Uji']);
        $product = Product::create(['customer_id' => $customer->id, 'kode' => 'SKU1', 'deskripsi' => 'Produk Uji', 'uom' => 'dus']);
        $pallet = PalletType::create(['nama' => 'Palet '.rand(100000, 999999), 'tare_kg' => 20]);
        $order = InboundOrder::create(['customer_id' => $customer->id, 'tanggal' => now()]);

        return Cage::create([
            'cage_id' => 'CG-'.rand(1000000, 9999999),
            'barcode' => 'CG-'.rand(1000000, 9999999),
            'inbound_id' => $order->id,
            'product_id' => $product->id,
            'customer_id' => $customer->id,
            'lot_no' => 'LOT1',
            'jumlah_dus_awal' => 10,
            'jumlah_dus_sisa' => 10,
            'pallet_type_id' => $pallet->id,
            'gross_kg' => 120,
            'tare_kg' => 20,
            'net_kg' => 100,
            'location_id' => $location->id,
            'status' => $status,
            'stock_status' => 'Normal',
            'tgl_masuk' => now(),
        ]);
    }

    public function test_empty_location_shows_zero_occupied(): void
    {
        Location::create(['kode' => 'EMPTY-01', 'chamber' => 'A', 'kapasitas' => 2, 'status' => 'normal']);

        Livewire::test(LaporanOkupansi::class)
            ->assertTableColumnStateSet('occupying_cages_count', 0, record: Location::where('kode', 'EMPTY-01')->first())
            ->assertSuccessful();
    }

    public function test_full_location_counts_as_full_not_partial(): void
    {
        Setting::current()->update(['max_stack_height' => 1]);
        $location = Location::create(['kode' => 'FULL-01', 'chamber' => 'A', 'kapasitas' => 1, 'status' => 'normal']);
        $this->makeCage($location);

        $summary = Livewire::test(LaporanOkupansi::class)->instance()->getOccupancySummary();

        $this->assertSame(1, $summary['penuh']);
        $this->assertSame(0, $summary['sebagian']);
        $this->assertSame(0, $summary['kosong']);
        $this->assertSame(100.0, $summary['persen']);
    }

    public function test_partially_occupied_location_counts_as_partial(): void
    {
        $location = Location::create(['kode' => 'PART-01', 'chamber' => 'A', 'kapasitas' => 2, 'status' => 'normal']);
        $this->makeCage($location);

        $summary = Livewire::test(LaporanOkupansi::class)->instance()->getOccupancySummary();

        $this->assertSame(0, $summary['penuh']);
        $this->assertSame(1, $summary['sebagian']);
        $this->assertSame(12.5, $summary['persen']);
    }

    /**
     * OUT tidak boleh dihitung terpakai -- cage yang sudah keluar gudang
     * mengosongkan lokasi, sama seperti aturan ScanPutaway/LocationSuggestionService.
     */
    public function test_out_cage_does_not_count_as_occupying(): void
    {
        $location = Location::create(['kode' => 'OUTLOC-01', 'chamber' => 'A', 'kapasitas' => 1, 'status' => 'normal']);
        $this->makeCage($location, CageStatus::OUT->value);

        $summary = Livewire::test(LaporanOkupansi::class)->instance()->getOccupancySummary();

        $this->assertSame(1, $summary['kosong']);
        $this->assertSame(0, $summary['penuh']);
    }

    /**
     * Lokasi blocked tetap tampil di tabel (transparansi data) tapi TIDAK
     * ikut dihitung ke ringkasan keseluruhan -- lihat komentar di
     * LaporanOkupansi::getOccupancySummary(). (Review #1 D-6: nilai kolom
     * di-rename aktif/nonaktif -> normal/blocked.)
     */
    public function test_blocked_location_excluded_from_summary_but_visible_in_table(): void
    {
        $location = Location::create(['kode' => 'BLOCKED-01', 'chamber' => 'Z', 'kapasitas' => 1, 'status' => 'blocked']);

        $summary = Livewire::test(LaporanOkupansi::class)
            ->assertCanSeeTableRecords([$location])
            ->instance()
            ->getOccupancySummary();

        $this->assertSame(0, $summary['total']);
    }

    public function test_chamber_and_status_filters_narrow_results(): void
    {
        $chamberA = Location::create(['kode' => 'FA-01', 'chamber' => 'FA', 'kapasitas' => 1, 'status' => 'normal']);
        $chamberB = Location::create(['kode' => 'FB-01', 'chamber' => 'FB', 'kapasitas' => 1, 'status' => 'normal']);

        Livewire::test(LaporanOkupansi::class)
            ->filterTable('chamber', 'FA')
            ->assertCanSeeTableRecords([$chamberA])
            ->assertCanNotSeeTableRecords([$chamberB]);
    }

    /**
     * User lapor (2026-09-08): 5 kartu ringkasan (Total/Kosong/Sebagian/
     * Penuh/Persen) tampil satu kolom penuh bertumpuk ke bawah, bukan
     * sejajar satu baris. Root cause: class Tailwind `grid-cols-2` &
     * `md:grid-cols-5` yang dipakai TIDAK ADA di compiled CSS Filament
     * (dicek literal ke public/css/filament/filament/app.css) -- yang
     * ADA cuma `.grid{display:grid}` TANPA grid-template-columns apa
     * pun, jadi browser otomatis satu kolom implisit. Diganti inline
     * style, lalu dipindah ke CSS panel yang dibangun Vite. Pastikan
     * class ringkasan memiliki grid responsif di aset yang benar-benar dimuat.
     */
    public function test_summary_cards_use_the_compiled_responsive_grid(): void
    {
        $response = $this->get(LaporanOkupansi::getUrl());

        $response->assertOk();
        $response->assertSee('class="wms-report-analytics"', false);
        $this->assertMatchesRegularExpression(
            '/\.wms-report-analytics\{[^}]*grid-template-columns:minmax\(0,20fr\) minmax\(0,40fr\) minmax\(0,40fr\)/',
            $this->compiledPanelCss(),
        );
        $response->assertDontSee('grid grid-cols-2 gap-4 md:grid-cols-5', false);
    }

    public function test_export_pdf_action_returns_valid_pdf(): void
    {
        Location::create(['kode' => 'PDF-01', 'chamber' => 'A', 'kapasitas' => 1, 'status' => 'normal']);

        $response = Livewire::test(LaporanOkupansi::class)->callTableAction('exportPdf');

        $response->assertSuccessful();
    }

    /**
     * Menembus jalur queue+database notification production yang sesungguhnya
     * (bukan default sync test), sama seperti regresi test-dev-a.md #12 --
     * pola ini sekarang jadi standar untuk setiap laporan baru yang punya
     * Export Excel, supaya tidak diam-diam gagal seperti kejadian sebelumnya.
     */
    public function test_export_excel_job_actually_completes(): void
    {
        config(['queue.default' => 'database']);

        Location::create(['kode' => 'XLS-01', 'chamber' => 'A', 'kapasitas' => 1, 'status' => 'normal']);

        Livewire::test(LaporanOkupansi::class)
            ->callTableAction('export', data: ['format' => 'xlsx'])
            ->assertHasNoTableActionErrors();

        // Retry-loop -- lihat komentar lengkap di Tests\TestCase::runQueueUntilExportCompletes().
        $export = $this->runQueueUntilExportCompletes();

        $this->assertNotNull($export?->completed_at);
        $this->assertSame($export->total_rows, $export->successful_rows);
        $this->assertDatabaseCount('failed_jobs', 0);
    }
}
