<?php

namespace Tests\Feature;

use App\CageStatus;
use App\Filament\Pages\ScanPutaway;
use App\Models\ActivityLog;
use App\Models\Cage;
use App\Models\CageAsset;
use App\Models\Customer;
use App\Models\InboundOrder;
use App\Models\Location;
use App\Models\PalletType;
use App\Models\Setting;
use App\Models\Product;
use App\Models\User;
use App\Services\LocationSuggestionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Bagian B / B2 (spek 4.4/5.4): pilih lokasi tersedia lewat tombol di
 * Scan Putaway, satu jalur validasi dengan scan.
 */
class PilihLokasiPutawayTest extends TestCase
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

    private function lokasi(string $kode, ?int $kapasitas = 1, string $status = 'normal'): Location
    {
        [$k, $l] = explode('-L', $kode);

        return Location::create(['kode' => $kode, 'chamber' => $k, 'level' => $l, 'kapasitas' => $kapasitas, 'status' => $status]);
    }

    private function cage(CageStatus $status = CageStatus::PENDING, ?Location $loc = null): Cage
    {
        $n = ++$this->n;
        $asset = CageAsset::create(['kode' => "P-{$n}", 'barcode' => "P-{$n}", 'pallet_type_id' => $this->pallet->id]);

        return Cage::create([
            'cage_asset_id' => $asset->id, 'inbound_id' => $this->order->id, 'product_id' => $this->product->id, 'customer_id' => $this->customer->id,
            'jumlah_dus_awal' => 1, 'jumlah_dus_sisa' => 1, 'pallet_type_id' => $this->pallet->id, 'gross_kg' => 30, 'tare_kg' => 20, 'net_kg' => 10,
            'lot_no' => 'L', 'status' => $status, 'stock_status' => 'Normal', 'tgl_masuk' => now()->toDateString(), 'location_id' => $loc?->id,
        ]);
    }

    public function test_list_excludes_blocked_and_full_and_includes_stacks_with_room(): void
    {
        $ok = $this->lokasi('4K-L1');
        $penuh = $this->lokasi('4K-L2');
        foreach (range(1, Setting::maxStackHeight()) as $level) {
            $this->cage(CageStatus::STORED, $penuh);
        }
        $blocked = $this->lokasi('4K-L3', 1, 'blocked');
        $bebas = $this->lokasi('4K-L4', null);
        $this->cage(CageStatus::STORED, $bebas);
        $this->cage(CageStatus::STORED, $bebas);

        $kode = app(LocationSuggestionService::class)->availableLocations()->pluck('kode')->all();

        $this->assertSame(['4K-L1', '4K-L4'], $kode);
        $this->assertNotContains($penuh->kode, $kode);
        $this->assertNotContains($blocked->kode, $kode);
    }

    public function test_list_is_natural_ordered_and_filterable_by_kamar(): void
    {
        foreach (['4K-L10', '4K-L2', '5K-L1', '4K-L1'] as $k) {
            $this->lokasi($k);
        }
        $svc = app(LocationSuggestionService::class);

        $this->assertSame(['4K-L1', '4K-L2', '4K-L10', '5K-L1'], $svc->availableLocations()->pluck('kode')->all());
        $this->assertSame(['4K-L1', '4K-L2', '4K-L10'], $svc->availableLocations('4K')->pluck('kode')->all());
        $this->assertSame(['4K', '5K'], $svc->availableChambers());
    }

    public function test_page_shows_list_only_after_cage_scanned_with_suggested_first(): void
    {
        $this->lokasi('4K-L1');
        $this->lokasi('4K-L2');
        $cage = $this->cage();

        Livewire::test(ScanPutaway::class)
            ->assertDontSee('Atau pilih lokasi tersedia')
            ->call('scan', $cage->cage_id)
            ->assertSee('Atau pilih lokasi tersedia')
            ->assertSee('Baris')->assertSee('Kolom')->assertSee('Periksa peletakan');
    }

    public function test_scan_of_front_cell_waits_while_the_back_can_receive_the_cage(): void
    {
        $front = Location::create(['chamber' => '5', 'block' => 'A', 'lane' => 1, 'depth' => 1]);
        $back = Location::create(['chamber' => '5', 'block' => 'A', 'lane' => 1, 'depth' => 2]);
        $cage = $this->cage();

        Livewire::test(ScanPutaway::class)->call('scan', $cage->barcode)
            ->assertSet('suggestedLocationId', $back->id)
            ->call('scan', $front->kode)->assertSet('step', 'location')
            ->assertSet('message', 'Isi petak belakang terlebih dahulu.')->assertSet('scannedLocationId', null)
            ->call('scan', $back->kode)->assertSet('step', 'confirm')
            ->call('savePutaway')->assertSet('status', 'success');
        $this->assertSame($back->id, $cage->fresh()->location_id);
    }

    public function test_suggestion_is_first_in_the_list(): void
    {
        Setting::current()->update(['max_stack_height' => 1]);
        $this->lokasi('4K-L1');
        $this->lokasi('4K-L2');
        $cage = $this->cage();
        // SKU yang sama sudah ada di kamar 4K (4K-L1 penuh) => saran dikelompokkan
        // ke 4K-L2, padahal 3K-L1 lebih awal secara urutan natural.
        $this->cage(CageStatus::STORED, Location::where('kode', '4K-L1')->first());
        $this->lokasi('3K-L1');

        $t = Livewire::test(ScanPutaway::class)->call('scan', $cage->cage_id);

        $this->assertSame('4K-L2', $t->get('availableLocations')->first()->kode);
        $this->assertSame('4K', $t->get('kamarFilter'));
        $this->assertSame(['4K-L2'], $t->get('availableLocations')->pluck('kode')->all());
        $this->assertSame($t->get('suggestedLocationId'), $t->get('availableLocations')->first()->id);
    }

    public function test_picking_suggested_location_requires_save(): void
    {
        $saran = $this->lokasi('4K-L1');
        $cage = $this->cage();

        Livewire::test(ScanPutaway::class)
            ->call('scan', $cage->cage_id)
            ->call('pickLocation', $saran->id)
            ->assertSet('step', 'confirm')->call('savePutaway')
            ->assertSet('step', 'cage');

        $this->assertSame(CageStatus::STORED, $cage->fresh()->status);
        $this->assertSame($saran->id, $cage->fresh()->location_id);
        $this->assertNotNull($cage->fresh()->nomor_code, 'jalur pilih = jalur scan (Code tetap dibuat)');
    }

    public function test_picking_other_location_goes_to_confirm_reason_and_needs_reason(): void
    {
        $this->lokasi('4K-L1');
        $lain = $this->lokasi('4K-L2');
        $cage = $this->cage();

        $t = Livewire::test(ScanPutaway::class)
            ->call('scan', $cage->cage_id)
            ->call('pickLocation', $lain->id)
            ->assertSet('step', 'confirm');

        $this->assertSame(CageStatus::PENDING, $cage->fresh()->status);

        $t->call('savePutaway'); // tanpa alasan
        $this->assertSame(CageStatus::PENDING, $cage->fresh()->status);

        $t->set('reason', 'lainnya')->call('savePutaway');
        $this->assertSame(CageStatus::STORED, $cage->fresh()->status);
        $this->assertSame($lain->id, $cage->fresh()->location_id);
    }

    public function test_pick_of_blocked_or_full_location_is_rejected_by_the_same_validation(): void
    {
        Setting::current()->update(['max_stack_height' => 1]);
        $this->lokasi('4K-L1');
        $blocked = $this->lokasi('4K-L2', 1, 'blocked');
        $penuh = $this->lokasi('4K-L3');
        $this->cage(CageStatus::STORED, $penuh);
        $cage = $this->cage();

        foreach ([$blocked, $penuh] as $lokasi) {
            Livewire::test(ScanPutaway::class)
                ->call('scan', $cage->cage_id)
                ->call('pickLocation', $lokasi->id)
                ->assertSet('step', 'location');
        }

        $this->assertSame(CageStatus::PENDING, $cage->fresh()->status);
    }

    public function test_location_below_global_capacity_can_be_picked_even_with_many_cages(): void
    {
        $bebas = $this->lokasi('4K-L1', null);
        foreach (range(1, 5) as $i) {
            $this->cage(CageStatus::STORED, $bebas);
        }
        $cage = $this->cage();

        Livewire::test(ScanPutaway::class)
            ->call('scan', $cage->cage_id)
            ->call('pickLocation', $bebas->id)->call('savePutaway');

        $this->assertSame($bebas->id, $cage->fresh()->location_id);
    }

    public function test_double_tap_is_idempotent_and_pick_outside_location_step_is_ignored(): void
    {
        $saran = $this->lokasi('4K-L1', null);
        $cage = $this->cage();

        $t = Livewire::test(ScanPutaway::class);
        $t->call('pickLocation', $saran->id); // step 'cage' -> diabaikan
        $this->assertSame(CageStatus::PENDING, $cage->fresh()->status);

        $t->call('scan', $cage->cage_id)->call('pickLocation', $saran->id)->call('pickLocation', $saran->id)->call('savePutaway')->call('savePutaway');

        $this->assertSame(1, Cage::where('location_id', $saran->id)->count());
        $this->assertSame(1, ActivityLog::where('aksi', 'putaway.scan')->count());
    }

    public function test_kamar_filter_narrows_list_and_resets_after_putaway(): void
    {
        $this->lokasi('4K-L1');
        $this->lokasi('5K-L1');
        $cage = $this->cage();

        $t = Livewire::test(ScanPutaway::class)
            ->call('scan', $cage->cage_id)
            ->call('setKamarFilter', '5K');

        $this->assertSame(['5K-L1'], $t->get('availableLocations')->pluck('kode')->all());

        $t->call('pickLocation', Location::where('kode', '4K-L1')->value('id'))->call('savePutaway');
        $t->assertSet('kamarFilter', null);
    }
}
