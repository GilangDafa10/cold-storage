<?php

namespace Tests\Feature;

use App\CageStatus;
use App\Filament\Resources\LocationResource\Pages\CreateLocation;
use App\Filament\Resources\LocationResource\Pages\EditLocation;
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
 * Revisi P2-5 (format kode lokasi <kamar>-L<level>) & P2-6 (generate massal).
 */
class LokasiFormatBaruTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->actingAs(User::factory()->supervisor()->create());
    }

    public function test_create_composes_kode_from_kamar_and_level(): void
    {
        Livewire::test(CreateLocation::class)
            ->fillForm(['chamber' => '4K', 'baris' => 1, 'kolom' => 1, 'kapasitas' => 1, 'status' => 'normal'])
            ->call('create')
            ->assertHasNoFormErrors();

        $this->assertDatabaseHas('locations', ['kode' => '4K-01-01', 'chamber' => '4K', 'baris' => '01', 'kolom' => 1]);
    }

    public function test_create_rejects_duplicate_kamar_level(): void
    {
        Location::create(['kode' => '4K-01-01', 'chamber' => '4K', 'baris' => '01', 'kolom' => 1, 'kapasitas' => 1, 'status' => 'normal']);

        Livewire::test(CreateLocation::class)
            ->fillForm(['chamber' => '4K', 'baris' => 1, 'kolom' => 1, 'kapasitas' => 1, 'status' => 'normal'])
            ->call('create')
            ->assertHasErrors();

        $this->assertSame(1, Location::count());
    }

    public function test_kode_is_locked_on_edit_and_legacy_location_stays_editable(): void
    {
        $legacy = Location::create(['kode' => 'A-01-1', 'chamber' => 'A', 'baris' => '01', 'level' => '1', 'kapasitas' => 1, 'status' => 'normal']);

        Livewire::test(EditLocation::class, ['record' => $legacy->getRouteKey()])
            ->assertFormFieldIsDisabled('kode')
            ->assertFormFieldIsDisabled('chamber')
            ->fillForm(['kapasitas' => 3])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame('A-01-1', $legacy->fresh()->kode);
        $this->assertEquals(3, $legacy->fresh()->kapasitas);
    }

    public function test_generate_massal_creates_all_levels_and_is_idempotent(): void
    {
        $r1 = app(LocationBatchGenerator::class)->generate('4k', 5, 1, 2);
        $this->assertSame(5, $r1['created']);
        $this->assertSame(['4K-01-01', '4K-02-01', '4K-03-01', '4K-04-01', '4K-05-01'], Location::orderBy('kode')->pluck('kode')->all());
        $this->assertTrue(Location::pluck('kapasitas')->every(fn ($k) => (int) $k === 2));

        $r2 = app(LocationBatchGenerator::class)->generate('4K', 7, 1, 2);
        $this->assertSame(2, $r2['created']);
        $this->assertSame(5, $r2['skipped']);
        $this->assertSame(7, Location::count(), 'tidak duplikat, tidak error');
    }

    public function test_generate_massal_does_not_overwrite_existing_location(): void
    {
        Location::create(['kode' => '4K-02-01', 'chamber' => '4K', 'baris' => '02', 'kolom' => 1, 'kapasitas' => 9, 'status' => 'blocked']);

        app(LocationBatchGenerator::class)->generate('4K', 3, 1);

        $this->assertEquals(9, Location::where('kode', '4K-02-01')->value('kapasitas'));
        $this->assertSame('blocked', Location::where('kode', '4K-02-01')->value('status'));
    }

    public function test_generate_massal_action_from_list_page(): void
    {
        Livewire::test(ListLocations::class)
            ->callTableAction('generateMassal', data: ['kamar' => '2Q', 'jumlah_baris' => 3, 'jumlah_kolom' => 1, 'kapasitas' => 1])
            ->assertHasNoTableActionErrors();

        $this->assertSame(['2Q-01-01', '2Q-02-01', '2Q-03-01'], Location::orderBy('kode')->pluck('kode')->all());
    }

    public function test_generate_massal_rejects_invalid_kamar(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        app(LocationBatchGenerator::class)->generate('4K!', 3, 1);
    }

    public function test_suggestion_orders_levels_naturally_not_alphabetically(): void
    {
        // Tanpa urutan alami, L10 akan muncul SEBELUM L2 (string).
        app(LocationBatchGenerator::class)->generate('4K', 12, 1, 1);
        // Isi L1 supaya saran berikutnya harus L2, bukan L10.
        $customer = Customer::create(['kode' => 'C1', 'nama' => 'PT Uji']);
        $product = Product::create(['customer_id' => $customer->id, 'kode' => 'S1', 'deskripsi' => 'x', 'uom' => 'dus']);
        $pallet = PalletType::create(['nama' => 'P', 'tare_kg' => 20]);
        $order = InboundOrder::create(['customer_id' => $customer->id, 'tanggal' => now()]);
        $asset = CageAsset::create(['kode' => 'X-0001', 'barcode' => 'X-0001', 'pallet_type_id' => $pallet->id]);
        $cage = Cage::create([
            'cage_asset_id' => $asset->id, 'inbound_id' => $order->id, 'product_id' => $product->id, 'customer_id' => $customer->id,
            'jumlah_dus_awal' => 1, 'jumlah_dus_sisa' => 1, 'pallet_type_id' => $pallet->id, 'gross_kg' => 30, 'tare_kg' => 20, 'net_kg' => 10,
            'lot_no' => 'L', 'status' => CageStatus::PENDING, 'stock_status' => 'Normal', 'tgl_masuk' => now(),
        ]);
        Cage::create(array_merge($cage->only(['inbound_id', 'product_id', 'customer_id', 'jumlah_dus_awal', 'jumlah_dus_sisa', 'pallet_type_id', 'gross_kg', 'tare_kg', 'net_kg']), [
            'cage_asset_id' => CageAsset::create(['kode' => 'X-0002', 'barcode' => 'X-0002', 'pallet_type_id' => $pallet->id])->id,
            'lot_no' => 'L2', 'status' => CageStatus::STORED, 'stock_status' => 'Normal', 'tgl_masuk' => now(),
            'location_id' => Location::where('kode', '4K-01-01')->value('id'),
        ]));

        $this->assertSame('4K-02-01', app(LocationSuggestionService::class)->suggest($cage)->kode);
    }

    public function test_natural_order_scope_sorts_chamber_and_level_numerically(): void
    {
        foreach (['10K-L1', '4K-L1', '4K-L10', '4K-L2'] as $kode) {
            [$k, $l] = explode('-L', $kode);
            Location::create(['kode' => $kode, 'chamber' => $k, 'level' => $l, 'kapasitas' => 1, 'status' => 'normal']);
        }

        $this->assertSame(['4K-L1', '4K-L2', '4K-L10', '10K-L1'], Location::naturalOrder()->pluck('kode')->all());
    }
}
