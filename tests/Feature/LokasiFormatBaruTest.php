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
use App\Models\Setting;
use App\Models\Product;
use App\Models\User;
use App\Services\LocationBatchGenerator;
use App\Services\LocationSuggestionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Format kode lokasi lantai dan pembuatan lokasi massal.
 */
class LokasiFormatBaruTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->actingAs(User::factory()->supervisor()->create());
    }

    public function test_create_composes_kode_from_room_block_lane_and_depth(): void
    {
        Livewire::test(CreateLocation::class)
            ->fillForm(['layout_format' => 'block', 'chamber' => '4', 'block' => 'A', 'lane' => 1, 'depth' => 1, 'kapasitas' => 1, 'status' => 'normal'])
            ->call('create')
            ->assertHasNoFormErrors();

        $this->assertDatabaseHas('locations', ['kode' => '4-A01', 'chamber' => '4', 'block' => 'A', 'lane' => 1, 'depth' => 1]);
    }

    public function test_create_rejects_duplicate_block_coordinates(): void
    {
        Location::create(['kode' => '4-A01', 'chamber' => '4', 'block' => 'A', 'lane' => 1, 'depth' => 1, 'kapasitas' => 1, 'status' => 'normal']);

        Livewire::test(CreateLocation::class)
            ->fillForm(['layout_format' => 'block', 'chamber' => '4', 'block' => 'A', 'lane' => 1, 'depth' => 1, 'kapasitas' => 1, 'status' => 'normal'])
            ->call('create')
            ->assertHasErrors();

        $this->assertSame(1, Location::count());
    }

    public function test_create_forms_hide_and_reject_legacy_coordinates(): void
    {
        $legacy = ['layout_format' => 'legacy', 'chamber' => '1', 'baris' => 10, 'kolom' => 6];
        Livewire::test(CreateLocation::class)
            ->assertDontSee('Baris–kolom (lama)')
            ->fillForm($legacy)->call('create')->assertHasFormErrors(['layout_format' => 'in']);

        Livewire::test(ListLocations::class)->mountAction('create')
            ->assertDontSee('Baris–kolom (lama)')
            ->setActionData($legacy)->callMountedAction()->assertHasActionErrors(['layout_format' => 'in']);

        $this->assertDatabaseCount('locations', 0);
    }

    public function test_kode_is_locked_on_edit_and_legacy_location_stays_editable(): void
    {
        $legacy = Location::create(['kode' => 'A-01-1', 'chamber' => 'A', 'baris' => '01', 'level' => '1', 'kapasitas' => 1, 'status' => 'normal']);

        Livewire::test(EditLocation::class, ['record' => $legacy->getRouteKey()])
            ->assertFormFieldIsDisabled('kode')
            ->assertFormFieldIsDisabled('chamber')
            ->fillForm(['status' => 'blocked'])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame('A-01-1', $legacy->fresh()->kode);
        $this->assertSame('blocked', $legacy->fresh()->status);
        $this->assertEquals(8, $legacy->fresh()->kapasitas);
    }

    public function test_generate_massal_creates_all_positions_and_is_idempotent(): void
    {
        $r1 = app(LocationBatchGenerator::class)->generateBlock('4', 'A', 1, 5);
        $this->assertSame(5, $r1['created']);
        $this->assertSame(['4-A01', '4-A02', '4-A03', '4-A04', '4-A05'], Location::orderBy('kode')->pluck('kode')->all());
        $this->assertTrue(Location::pluck('kapasitas')->every(fn ($k) => (int) $k === 8));

        $r2 = app(LocationBatchGenerator::class)->generateBlock('4', 'A', 1, 7);
        $this->assertSame(2, $r2['created']);
        $this->assertSame(5, $r2['skipped']);
        $this->assertSame(7, Location::count(), 'tidak duplikat, tidak error');
    }

    public function test_generate_massal_does_not_overwrite_existing_location(): void
    {
        Location::create(['kode' => '4-A02', 'chamber' => '4', 'block' => 'A', 'lane' => 1, 'depth' => 2, 'kapasitas' => 9, 'status' => 'blocked']);

        app(LocationBatchGenerator::class)->generateBlock('4', 'A', 1, 3);

        $this->assertEquals(8, Location::where('kode', '4-A02')->value('kapasitas'));
        $this->assertSame('blocked', Location::where('kode', '4-A02')->value('status'));
    }

    public function test_generate_massal_action_from_list_page(): void
    {
        Livewire::test(ListLocations::class)
            ->callAction(['create', 'generateMassal'], data: ['format' => 'block', 'kamar' => '2', 'blok' => 'A', 'nomor_awal' => 1, 'nomor_akhir' => 3, 'kapasitas' => 1])
            ->assertHasNoTableActionErrors();

        $this->assertSame(['2-A01', '2-A02', '2-A03'], Location::orderBy('kode')->pluck('kode')->all());
    }

    public function test_generate_massal_hides_and_rejects_legacy_format(): void
    {
        Livewire::test(ListLocations::class)->mountAction(['create', 'generateMassal'])
            ->assertDontSee('Baris–kolom (lama)')
            ->setActionData(['format' => 'legacy', 'kamar' => '1', 'jumlah_baris' => 1, 'jumlah_kolom' => 1])
            ->callMountedAction()->assertHasActionErrors(['format' => 'in']);

        $this->assertDatabaseCount('locations', 0);
    }

    public function test_generate_massal_rejects_invalid_kamar(): void
    {
        $this->expectException(\Illuminate\Validation\ValidationException::class);

        app(LocationBatchGenerator::class)->generateBlock('4K!', 'A', 1, 3);
    }

    public function test_suggestion_orders_levels_naturally_not_alphabetically(): void
    {
        Setting::current()->update(['max_stack_height' => 1]);
        // Tanpa urutan alami, L10 akan muncul SEBELUM L2 (string).
        foreach (range(1, 12) as $row) {
            Location::create(['kode' => Location::composeKode('4', $row, 1), 'chamber' => '4',
                'baris' => sprintf('%02d', $row), 'kolom' => 1, 'kapasitas' => 1, 'status' => 'normal']);
        }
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
            'location_id' => Location::where('kode', '4-01-01')->value('id'),
        ]));

        $this->assertSame('4-02-01', app(LocationSuggestionService::class)->suggest($cage)->kode);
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
