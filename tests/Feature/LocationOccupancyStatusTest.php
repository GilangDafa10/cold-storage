<?php

namespace Tests\Feature;

use App\CageStatus;
use App\Filament\Pages\ScanPutaway;
use App\Filament\Resources\LocationResource;
use App\Filament\Resources\LocationResource\Pages\CreateLocation;
use App\Models\Cage;
use App\Models\Customer;
use App\Models\InboundOrder;
use App\Models\Location;
use App\Models\PalletType;
use App\Models\Product;
use App\Models\User;
use App\Services\LocationSuggestionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Review #1 D-6 (2026-08-31): Master Lokasi dulu tampilkan status "aktif"
 * untuk SEMUA lokasi (termasuk yang sudah penuh), padahal prd.md §4.4 minta
 * tiga state: kosong / terisi / blocked. Ini menguji Location::occupancyStatus()
 * dan tabel LocationResource yang memakainya, terpisah dari LaporanOkupansiTest
 * yang menguji ringkasan okupansi keseluruhan (bukan status per-baris ini).
 */
class LocationOccupancyStatusTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->actingAs(User::factory()->create());
    }

    protected function makeCageAt(Location $location, string $status = 'STORED'): Cage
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

    public function test_location_form_uses_client_facing_copy_without_internal_references(): void
    {
        Livewire::test(CreateLocation::class)
            ->assertSee('Ketersediaan Lokasi')
            ->assertSee('Tidak Dapat Digunakan')
            ->assertDontSee('prd.md');
    }

    public function test_add_location_action_requires_numeric_room_and_coordinates_and_composes_unique_code(): void
    {
        $page = Livewire::test(LocationResource\Pages\ListLocations::class)
            ->assertSee('Kode lokasi lantai memakai format seperti 5-B17');
        $page->mountAction('create')->setActionData(['layout_format' => 'block', 'chamber' => 'DMO1', 'block' => 'A', 'lane' => 1, 'depth' => 1, 'kapasitas' => 10, 'status' => 'normal'])
            ->callMountedAction()->assertHasActionErrors(['chamber']);
        $this->assertSame(0, Location::count());
        $page->setActionData(['layout_format' => 'block', 'chamber' => '1', 'block' => null, 'lane' => null, 'depth' => null, 'kapasitas' => 10, 'status' => 'normal'])
            ->callMountedAction()->assertHasActionErrors(['block', 'lane', 'depth']);
        $page->setActionData(['layout_format' => 'block', 'chamber' => '1', 'block' => 'C', 'lane' => 3, 'depth' => 1, 'kapasitas' => 10, 'status' => 'normal'])
            ->callMountedAction()->assertHasNoActionErrors();
        $this->assertDatabaseHas('locations', ['kode' => '1-C05', 'chamber' => '1', 'baris' => 'C', 'kolom' => 5]);
        $page->mountAction('create')->setActionData(['layout_format' => 'block', 'chamber' => '1', 'block' => 'C', 'lane' => 3, 'depth' => 1, 'kapasitas' => 10, 'status' => 'normal'])
            ->callMountedAction()->assertHasActionErrors(['depth']);
        $this->assertSame(1, Location::count());
    }

    public function test_empty_normal_location_shows_kosong(): void
    {
        $location = Location::create(['kode' => 'A-01-1', 'chamber' => 'A', 'kapasitas' => 1, 'status' => 'normal']);

        $this->assertSame('kosong', $location->occupancyStatus());

        Livewire::test(LocationResource\Pages\ListLocations::class)
            ->assertTableColumnStateSet('occupancy_status', 'kosong', $location);
    }

    public function test_fully_occupied_location_shows_terisi_even_though_column_says_normal(): void
    {
        $location = Location::create(['kode' => 'A-02-1', 'chamber' => 'A', 'kapasitas' => 1, 'status' => 'normal']);
        $this->makeCageAt($location);

        // Ini persis kasus D-6: raw column masih 'normal' (bukan sesuatu
        // yang disebut "penuh"), tapi status yang dilihat user harus
        // "terisi" karena okupansinya sudah penuh.
        $this->assertSame('normal', $location->status);
        $this->assertSame('terisi', $location->occupancyStatus());

        Livewire::test(LocationResource\Pages\ListLocations::class)
            ->assertTableColumnStateSet('occupancy_status', 'terisi', $location);
    }

    public function test_blocked_location_shows_blocked_regardless_of_occupancy(): void
    {
        $emptyBlocked = Location::create(['kode' => 'A-03-1', 'chamber' => 'A', 'kapasitas' => 1, 'status' => 'blocked']);
        $this->assertSame('blocked', $emptyBlocked->occupancyStatus());

        $occupiedBlocked = Location::create(['kode' => 'A-04-1', 'chamber' => 'A', 'kapasitas' => 1, 'status' => 'blocked']);
        $this->makeCageAt($occupiedBlocked);
        $this->assertSame('blocked', $occupiedBlocked->fresh()->occupancyStatus());
    }

    public function test_out_cage_does_not_count_towards_terisi(): void
    {
        $location = Location::create(['kode' => 'A-05-1', 'chamber' => 'A', 'kapasitas' => 1, 'status' => 'normal']);
        $this->makeCageAt($location, CageStatus::OUT->value);

        $this->assertSame('kosong', $location->fresh()->occupancyStatus());
    }

    public function test_occupancy_status_filter_narrows_table_results(): void
    {
        $kosong = Location::create(['kode' => 'F-01-1', 'chamber' => 'F', 'kapasitas' => 1, 'status' => 'normal']);
        $terisi = Location::create(['kode' => 'F-02-1', 'chamber' => 'F', 'kapasitas' => 1, 'status' => 'normal']);
        $this->makeCageAt($terisi);
        $blocked = Location::create(['kode' => 'F-03-1', 'chamber' => 'F', 'kapasitas' => 1, 'status' => 'blocked']);

        Livewire::test(LocationResource\Pages\ListLocations::class)
            ->filterTable('occupancy_status', 'kosong')
            ->assertCanSeeTableRecords([$kosong])
            ->assertCanNotSeeTableRecords([$terisi, $blocked]);

        Livewire::test(LocationResource\Pages\ListLocations::class)
            ->filterTable('occupancy_status', 'terisi')
            ->assertCanSeeTableRecords([$terisi])
            ->assertCanNotSeeTableRecords([$kosong, $blocked]);

        Livewire::test(LocationResource\Pages\ListLocations::class)
            ->filterTable('occupancy_status', 'blocked')
            ->assertCanSeeTableRecords([$blocked])
            ->assertCanNotSeeTableRecords([$kosong, $terisi]);
    }

    /**
     * Review #1 D-6: lokasi blocked wajib dikecualikan dari saran putaway
     * DAN ditolak kalau tetap dipilih manual/scan langsung.
     */
    public function test_scan_putaway_rejects_blocked_location(): void
    {
        $customer = Customer::create(['kode' => 'CUST1', 'nama' => 'PT Uji']);
        $product = Product::create(['customer_id' => $customer->id, 'kode' => 'SKU1', 'deskripsi' => 'Produk Uji', 'uom' => 'dus']);
        $pallet = PalletType::create(['nama' => 'Palet Uji', 'tare_kg' => 20]);
        $order = InboundOrder::create(['customer_id' => $customer->id, 'tanggal' => now()]);
        $blockedLocation = Location::create(['kode' => 'BLOCKED-01', 'chamber' => 'Z', 'kapasitas' => 1, 'status' => 'blocked']);

        $cage = Cage::create([
            'cage_id' => 'CG-BLOCK-TEST', 'barcode' => 'CG-BLOCK-TEST', 'inbound_id' => $order->id,
            'product_id' => $product->id, 'customer_id' => $customer->id,
            'jumlah_dus_awal' => 10, 'jumlah_dus_sisa' => 10, 'pallet_type_id' => $pallet->id,
            'gross_kg' => 220, 'tare_kg' => 20, 'net_kg' => 200, 'lot_no' => 'LOT1',
            'status' => CageStatus::PENDING, 'stock_status' => 'Normal', 'tgl_masuk' => now()->toDateString(),
        ]);

        Livewire::test(ScanPutaway::class)
            ->call('scan', 'CG-BLOCK-TEST')
            ->call('scan', $blockedLocation->kode)
            ->assertSet('status', 'error');

        $this->assertEquals(CageStatus::PENDING, $cage->fresh()->status, 'Cage tidak boleh tersimpan ke lokasi blocked');
    }

    /**
     * Review #1 D-6: LocationSuggestionService tidak boleh menyarankan
     * lokasi blocked walau itu satu-satunya lokasi "kosong" secara okupansi.
     */
    public function test_location_suggestion_never_picks_blocked_location(): void
    {
        $customer = Customer::create(['kode' => 'CUST1', 'nama' => 'PT Uji']);
        $product = Product::create(['customer_id' => $customer->id, 'kode' => 'SKU1', 'deskripsi' => 'Produk Uji', 'uom' => 'dus']);
        $pallet = PalletType::create(['nama' => 'Palet Uji', 'tare_kg' => 20]);
        $order = InboundOrder::create(['customer_id' => $customer->id, 'tanggal' => now()]);
        Location::create(['kode' => 'A-01-1', 'chamber' => 'A', 'kapasitas' => 1, 'status' => 'blocked']);

        $cage = Cage::create([
            'cage_id' => 'CG-SUGGEST-TEST', 'barcode' => 'CG-SUGGEST-TEST', 'inbound_id' => $order->id,
            'product_id' => $product->id, 'customer_id' => $customer->id,
            'jumlah_dus_awal' => 10, 'jumlah_dus_sisa' => 10, 'pallet_type_id' => $pallet->id,
            'gross_kg' => 220, 'tare_kg' => 20, 'net_kg' => 200, 'lot_no' => 'LOT1',
            'status' => CageStatus::PENDING, 'stock_status' => 'Normal', 'tgl_masuk' => now()->toDateString(),
        ]);

        $suggestion = app(LocationSuggestionService::class)->suggest($cage);

        $this->assertNull($suggestion, 'Tidak ada lokasi normal yang tersedia -- tidak boleh jatuh ke yang blocked');
    }
}
