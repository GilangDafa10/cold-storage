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
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\TestCase;

/** Kapasitas kosong atau angka dari master lama mengikuti tinggi tumpukan untuk petak lantai. */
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

    public function test_upgrade_normalizes_mixed_legacy_capacities_without_moving_stock_or_reservations(): void
    {
        $small = $this->lokasi('4K-01-01', 3);
        $large = $this->lokasi('4K-01-02', 10);
        $unbounded = $this->lokasi('4K-01-03', null);
        $stored = $this->cage(CageStatus::STORED, $small);
        $pending = $this->cage();
        $pending->update(['planned_location_id' => $large->id]);
        // Reconstruct the stored values exactly as they existed before this migration.
        foreach ([[$small, 3], [$large, 10], [$unbounded, null]] as [$location, $previous]) {
            DB::table('locations')->where('id', $location->id)->update(['kapasitas' => $previous]);
        }
        $migration = require database_path('migrations/2026_11_24_225619_add_max_stack_height_to_settings_table.php');
        $migration->up();
        $migration->up();

        $this->assertSame([8, 8, 8], Location::orderBy('id')->pluck('kapasitas')->all());
        $this->assertSame($small->id, $stored->fresh()->location_id);
        $this->assertSame(CageStatus::STORED, $stored->fresh()->status);
        $this->assertSame($large->id, $pending->fresh()->planned_location_id);
        $this->assertSame(CageStatus::PENDING, $pending->fresh()->status);
    }

    public function test_floor_model_helpers_apply_the_same_height_to_blank_and_numeric_input(): void
    {
        foreach ([$this->lokasi('4K-01-01', null), $this->lokasi('4K-L2', 2)] as $location) {
            $this->assertFalse($location->isUnlimited());
            $this->assertFalse($location->isFull(7));
            $this->assertTrue($location->isFull(8));
            $this->assertSame(1, $location->sisaKapasitas(7));
            $this->assertSame(0, $location->sisaKapasitas(9));
            $this->assertSame(50, $location->persenOkupansi(4));
        }
    }

    public function test_scan_can_put_away_the_eighth_cage_when_old_capacity_was_blank(): void
    {
        $lantai = $this->lokasi('4K-01-01', null);
        $this->isi($lantai, 7);
        $cage = $this->cage();

        Livewire::test(ScanPutaway::class)
            ->call('scan', $cage->cage_id)
            ->call('scan', $lantai->kode)->call('savePutaway');

        $this->assertSame(CageStatus::STORED, $cage->fresh()->status);
        $this->assertSame($lantai->id, $cage->fresh()->location_id);
    }

    public function test_scan_cannot_put_away_a_ninth_cage(): void
    {
        $penuh = $this->lokasi('4K-01-01', 1);
        $this->isi($penuh, 8);
        $cage = $this->cage();

        Livewire::test(ScanPutaway::class)
            ->call('scan', $cage->cage_id)
            ->call('scan', $penuh->kode)->call('savePutaway');

        $this->assertSame(CageStatus::PENDING, $cage->fresh()->status);
    }

    public function test_suggestion_accepts_floor_with_room_when_old_capacity_was_blank(): void
    {
        $lantai = $this->lokasi('4K-01-01', null);
        $this->isi($lantai, 4);

        $this->assertSame('4K-01-01', app(LocationSuggestionService::class)->suggest($this->cage())->kode);
    }

    public function test_suggestion_skips_full_floor_and_falls_back_to_empty_floor(): void
    {
        $penuh = $this->lokasi('4K-01-01', 1);
        $this->isi($penuh, 8);
        $this->lokasi('4K-L2', null);

        $this->assertSame('4K-L2', app(LocationSuggestionService::class)->suggest($this->cage())->kode);
    }

    public function test_table_filters_follow_actual_cage_presence(): void
    {
        $lantai = $this->lokasi('4K-01-01', null);
        $this->isi($lantai, 3);
        $penuh = $this->lokasi('4K-L2', 1);
        $this->isi($penuh, 8);
        $kosong = $this->lokasi('4K-L3', 2);

        Livewire::test(ListLocations::class)
            ->filterTable('occupancy_status', 'kosong')
            ->assertCanSeeTableRecords([$kosong])
            ->assertCanNotSeeTableRecords([$lantai, $penuh]);

        Livewire::test(ListLocations::class)
            ->filterTable('occupancy_status', 'terisi')
            ->assertCanSeeTableRecords([$lantai, $penuh])
            ->assertCanNotSeeTableRecords([$kosong]);
    }

    public function test_occupied_location_with_blank_input_is_terisi(): void
    {
        $lantai = $this->lokasi('4K-01-01', null);
        $this->isi($lantai, 10);

        $this->assertSame('terisi', $lantai->occupancyStatus());
    }

    public function test_summary_uses_the_global_capacity_of_all_floor_cells(): void
    {
        $lantai = $this->lokasi('4K-01-01', null);
        $this->isi($lantai, 5);
        $lokasiLain = $this->lokasi('4K-L2', 2);
        $this->isi($lokasiLain, 1);

        $summary = Location::occupancySummary();

        $this->assertSame(37.5, $summary['persen'], 'Enam cage tersebar di dua petak berkapasitas delapan.');
        $this->assertSame(0, $summary['penuh']);
        $this->assertSame(2, $summary['sebagian']);

        Location::query()->delete();
        $this->assertSame(0.0, Location::occupancySummary()['persen'], 'Tidak ada petak.');
    }

    public function test_occupancy_report_uses_global_capacity_for_floor_cells(): void
    {
        $lantai = $this->lokasi('4K-01-01', null);
        $this->isi($lantai, 5);
        $lokasiLain = $this->lokasi('4K-L2', 2);

        Livewire::test(LaporanOkupansi::class)
            ->assertSuccessful()
            ->assertTableColumnStateSet('kosong', 3, $lantai)
            ->assertTableColumnStateSet('okupansi_persen', '63%', $lantai)
            ->assertTableColumnStateSet('kosong', 8, $lokasiLain)
            ->assertTableColumnStateSet('okupansi_persen', '0%', $lokasiLain);
    }

    public function test_generator_uses_the_configured_height_for_every_floor_cell(): void
    {
        app(LocationBatchGenerator::class)->generateBlock('4', 'A', 1, 2);
        $this->assertSame(2, Location::where('kapasitas', 8)->count());
    }

    public function test_generate_massal_action_uses_height_from_settings(): void
    {
        Livewire::test(ListLocations::class)
            ->callAction(['create', 'generateMassal'], data: ['format' => 'block', 'kamar' => '2', 'blok' => 'A', 'nomor_awal' => 1, 'nomor_akhir' => 2])
            ->assertHasNoTableActionErrors();

        $this->assertSame(2, Location::where('kapasitas', 8)->count());
    }
}
