<?php

namespace Tests\Feature;

use App\CageStatus;
use App\Filament\Pages\LaporanOkupansi;
use App\Filament\Pages\ScanPutaway;
use App\Filament\Resources\LocationResource\Pages\ListLocations;
use App\Models\Cage;
use App\Models\CageAsset;
use App\Models\Customer;
use App\Models\InboundOrder;
use App\Models\Location;
use App\Models\PalletType;
use App\Models\Product;
use App\Models\User;
use App\Services\LocationBatchGenerator;
use App\Services\LocationSuggestionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Bagian A / A2 (K1): kapasitas lokasi NULL = tidak dibatasi. Satu test per
 * titik perbandingan -- bug jenis ini gagal DIAM-DIAM (PHP `3 >= null` true,
 * SQL `count < NULL` null).
 */
class KapasitasLokasiNullTest extends TestCase
{
    use RefreshDatabase;

    private Customer $customer;

    private Product $product;

    private PalletType $pallet;

    private InboundOrder $order;

    private int $n = 0;

    protected function setUp(): void
    {
        parent::setUp();

        $this->actingAs(User::factory()->supervisor()->create());
        $this->customer = Customer::create(['kode' => 'C1', 'nama' => 'PT Uji']);
        $this->product = Product::create(['customer_id' => $this->customer->id, 'kode' => 'SKU1', 'deskripsi' => 'x', 'uom' => 'dus']);
        $this->pallet = PalletType::create(['nama' => 'P', 'tare_kg' => 20]);
        $this->order = InboundOrder::create(['customer_id' => $this->customer->id, 'tanggal' => now()]);
    }

    private function lokasi(string $kode, ?int $kapasitas): Location
    {
        if (preg_match('/^(.+)-(\d{2})-(\d{2})$/', $kode, $parts)) {
            return Location::create(['kode' => $kode, 'chamber' => $parts[1], 'baris' => $parts[2], 'kolom' => (int) $parts[3], 'kapasitas' => $kapasitas, 'status' => 'normal']);
        }
        [$k, $l] = explode('-L', $kode);

        return Location::create(['kode' => $kode, 'chamber' => $k, 'level' => $l, 'kapasitas' => $kapasitas, 'status' => 'normal']);
    }

    private function cage(CageStatus $status = CageStatus::PENDING, ?Location $loc = null): Cage
    {
        $n = ++$this->n;
        $asset = CageAsset::create(['kode' => "K-{$n}", 'barcode' => "K-{$n}", 'pallet_type_id' => $this->pallet->id]);

        return Cage::create([
            'cage_asset_id' => $asset->id, 'inbound_id' => $this->order->id, 'product_id' => $this->product->id, 'customer_id' => $this->customer->id,
            'jumlah_dus_awal' => 1, 'jumlah_dus_sisa' => 1, 'pallet_type_id' => $this->pallet->id, 'gross_kg' => 30, 'tare_kg' => 20, 'net_kg' => 10,
            'lot_no' => 'L', 'status' => $status, 'stock_status' => 'Normal', 'tgl_masuk' => now()->toDateString(), 'location_id' => $loc?->id,
        ]);
    }

    private function isi(Location $loc, int $jumlah): void
    {
        for ($i = 0; $i < $jumlah; $i++) {
            $this->cage(CageStatus::STORED, $loc);
        }
    }

    public function test_model_helpers(): void
    {
        $bebas = $this->lokasi('4K-01-01', null);
        $terbatas = $this->lokasi('4K-L2', 2);

        $this->assertTrue($bebas->isUnlimited());
        $this->assertFalse($bebas->isFull(99));
        $this->assertNull($bebas->sisaKapasitas(99));
        $this->assertNull($bebas->persenOkupansi(99));

        $this->assertFalse($terbatas->isFull(1));
        $this->assertTrue($terbatas->isFull(2));
        $this->assertSame(0, $terbatas->sisaKapasitas(5));
        $this->assertSame(50, $terbatas->persenOkupansi(1));
    }

    public function test_putaway_to_unlimited_location_succeeds_even_with_5_cages_already_inside(): void
    {
        $bebas = $this->lokasi('4K-01-01', null);
        $this->isi($bebas, 5);
        $cage = $this->cage();

        Livewire::test(ScanPutaway::class)
            ->call('scan', $cage->cage_id)
            ->call('scan', $bebas->kode)->call('savePutaway');

        $this->assertSame(CageStatus::STORED, $cage->fresh()->status);
        $this->assertSame($bebas->id, $cage->fresh()->location_id);
    }

    public function test_putaway_to_numeric_location_still_rejects_when_full(): void
    {
        $penuh = $this->lokasi('4K-01-01', 1);
        $this->isi($penuh, 1);
        $cage = $this->cage();

        Livewire::test(ScanPutaway::class)
            ->call('scan', $cage->cage_id)
            ->call('scan', $penuh->kode);

        $this->assertSame(CageStatus::PENDING, $cage->fresh()->status);
    }

    public function test_suggestion_still_suggests_unlimited_location(): void
    {
        $bebas = $this->lokasi('4K-01-01', null);
        $this->isi($bebas, 4);

        $this->assertSame('4K-01-01', app(LocationSuggestionService::class)->suggest($this->cage())->kode);
    }

    public function test_suggestion_skips_full_numeric_location_and_falls_to_unlimited(): void
    {
        $penuh = $this->lokasi('4K-01-01', 1);
        $this->isi($penuh, 1);
        $this->lokasi('4K-L2', null);

        $this->assertSame('4K-L2', app(LocationSuggestionService::class)->suggest($this->cage())->kode);
    }

    public function test_table_filters_follow_actual_cage_presence_including_unlimited_locations(): void
    {
        $bebas = $this->lokasi('4K-01-01', null);
        $this->isi($bebas, 3);
        $penuh = $this->lokasi('4K-L2', 1);
        $this->isi($penuh, 1);
        $kosong = $this->lokasi('4K-L3', 2);

        Livewire::test(ListLocations::class)
            ->filterTable('occupancy_status', 'kosong')
            ->assertCanSeeTableRecords([$kosong])
            ->assertCanNotSeeTableRecords([$bebas, $penuh]);

        Livewire::test(ListLocations::class)
            ->filterTable('occupancy_status', 'terisi')
            ->assertCanSeeTableRecords([$bebas, $penuh])
            ->assertCanNotSeeTableRecords([$kosong]);
    }

    public function test_unlimited_location_with_stock_is_terisi(): void
    {
        $bebas = $this->lokasi('4K-01-01', null);
        $this->isi($bebas, 10);

        $this->assertSame('terisi', $bebas->occupancyStatus());
    }

    public function test_summary_excludes_unlimited_from_percent_no_over_100_and_no_division_by_zero(): void
    {
        $bebas = $this->lokasi('4K-01-01', null);
        $this->isi($bebas, 5);
        $terbatas = $this->lokasi('4K-L2', 2);
        $this->isi($terbatas, 1);

        $summary = Location::occupancySummary();

        $this->assertSame(50.0, $summary['persen'], 'hanya 1/2 dari lokasi berkapasitas angka');
        $this->assertSame(0, $summary['penuh']);
        $this->assertSame(2, $summary['sebagian']);

        Location::query()->where('kapasitas', '!=', null)->delete();
        $this->assertSame(0.0, Location::occupancySummary()['persen'], 'semua tanpa batas: tidak ada pembagian nol');
    }

    public function test_okupansi_report_renders_unlimited_and_numeric_locations(): void
    {
        $bebas = $this->lokasi('4K-01-01', null);
        $this->isi($bebas, 5);
        $terbatas = $this->lokasi('4K-L2', 2);

        Livewire::test(LaporanOkupansi::class)
            ->assertSuccessful()
            ->assertTableColumnStateSet('kosong', 'Tidak dibatasi', $bebas)
            ->assertTableColumnStateSet('okupansi_persen', '-', $bebas)
            ->assertTableColumnStateSet('kosong', 2, $terbatas)
            ->assertTableColumnStateSet('okupansi_persen', '0%', $terbatas);
    }

    public function test_generator_without_capacity_creates_unlimited_locations_and_numeric_still_works(): void
    {
        app(LocationBatchGenerator::class)->generateBlock('4', 'A', 1, 2);
        app(LocationBatchGenerator::class)->generateBlock('5', 'A', 1, 1, 3);

        $this->assertNull(Location::where('kode', '4-A01')->value('kapasitas'));
        $this->assertSame(3, (int) Location::where('kode', '5-A01')->value('kapasitas'));
        $this->expectException(\Illuminate\Validation\ValidationException::class);
        app(LocationBatchGenerator::class)->generateBlock('6', 'A', 1, 1, 0);
    }

    public function test_generate_massal_action_with_blank_capacity(): void
    {
        Livewire::test(ListLocations::class)
            ->callAction(['create', 'generateMassal'], data: ['format' => 'block', 'kamar' => '2', 'blok' => 'A', 'nomor_awal' => 1, 'nomor_akhir' => 2, 'kapasitas' => null])
            ->assertHasNoTableActionErrors();

        $this->assertSame(2, Location::whereNull('kapasitas')->count());
    }
}
