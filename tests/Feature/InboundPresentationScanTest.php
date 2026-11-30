<?php

namespace Tests\Feature;

use App\CageAssetKondisi;
use App\CageStatus;
use App\Filament\Pages\InboundWork;
use App\Models\CageAsset;
use App\Models\Customer;
use App\Models\Location;
use App\Models\PalletType;
use App\Models\Product;
use App\Models\Setting;
use App\Models\User;
use App\Services\InboundIntakeService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class InboundPresentationScanTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private Customer $customer;

    private Product $product;

    private CageAsset $first;

    private CageAsset $second;

    private Location $location;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->actingAs($this->admin = User::factory()->admin()->create());
        $this->customer = Customer::create(['kode' => 'SCAN', 'nama' => 'Customer Scanner']);
        $this->product = Product::create(['customer_id' => $this->customer->id, 'kode' => 'SKU-SCAN', 'deskripsi' => 'Produk scanner', 'uom' => 'kg']);
        $pallet = PalletType::create(['nama' => 'Cage scanner', 'tare_kg' => 20]);
        $this->first = CageAsset::create(['kode' => 'C00001', 'barcode' => 'PLATE-1', 'pallet_type_id' => $pallet->id]);
        $this->second = CageAsset::create(['kode' => 'C00002', 'barcode' => 'PLATE-2', 'pallet_type_id' => $pallet->id]);
        $this->location = Location::create(['kode' => '1-01-01', 'chamber' => '1', 'baris' => '01', 'kolom' => 1, 'kapasitas' => 10]);
    }

    private function page()
    {
        return Livewire::test(InboundWork::class)->fillForm(['customer_id' => $this->customer->id, 'product_id' => $this->product->id]);
    }

    private function data(): array
    {
        return ['customer_id' => $this->customer->id, 'product_id' => $this->product->id, 'cage_asset_kode' => $this->first->kode,
            'gross_kg' => 120, 'tare_kg' => 20, 'lot_no' => 'LOT-SCAN', 'planned_location_id' => $this->location->id];
    }

    public function test_duplicate_scan_and_plate_alias_preserve_weight_tare_and_unsaved_stock(): void
    {
        $page = $this->page()->call('scanCage', $this->first->kode)->assertSet('data.tare_kg', null)
            ->set('data.tare_kg', 22)->set('data.tare_alasan', 'Timbang kosong aktual')->set('data.gross_kg', 120);
        foreach ([$this->first->kode, $this->first->barcode, $this->first->kode] as $scan) {
            $page->call('scanCage', $scan)->assertSet('data.cage_asset_kode', $this->first->kode)
                ->assertSet('data.tare_kg', 22)->assertSet('data.gross_kg', 120)->assertSet('data.tare_alasan', 'Timbang kosong aktual');
        }
        $this->assertDatabaseCount('cages', 0);
        $this->assertDatabaseCount('stock_movements', 0);
    }

    public function test_new_cage_before_save_is_rejected_and_original_draft_survives_reload(): void
    {
        $this->page()->call('scanCage', $this->first->kode)->set('data.gross_kg', 120)
            ->call('scanCage', $this->second->kode)->assertSet('data.cage_asset_kode', $this->first->kode)
            ->assertDispatched('inbound-scan-result', status: 'warning', message: 'Cage sebelumnya belum disimpan');
        Livewire::test(InboundWork::class)->assertSet('acceptedCageCode', $this->first->kode)
            ->assertSet('data.cage_asset_kode', $this->first->kode)->assertSet('data.gross_kg', 120)
            ->call('scanCage', $this->second->kode)->assertSet('data.cage_asset_kode', $this->first->kode);
        $this->assertDatabaseCount('cages', 0);
    }

    public function test_direct_field_change_uses_same_guard_without_overwriting_manual_tare(): void
    {
        $this->page()->fillForm(['cage_asset_kode' => $this->first->kode])->set('data.tare_kg', 23)
            ->fillForm(['cage_asset_kode' => $this->second->kode])->assertSet('data.cage_asset_kode', $this->first->kode)
            ->assertSet('data.tare_kg', 23);
    }

    public function test_unknown_scan_clears_input_and_derived_tare_and_can_be_retried(): void
    {
        $page = $this->page()->call('scanCage', 'UNKNOWN')->assertSet('data.cage_asset_kode', null)
            ->assertSet('data.tare_kg', null)->assertSet('acceptedCageCode', null)->assertHasFormErrors(['cage_asset_kode'])
            ->assertDispatched('inbound-scan-result', status: 'error');
        $page->call('scanCage', 'UNKNOWN')->assertSet('data.cage_asset_kode', null)
            ->call('scanCage', $this->first->kode)->assertSet('data.cage_asset_kode', $this->first->kode)
            ->assertHasNoFormErrors(['cage_asset_kode'])->assertSet('scanError', null);
    }

    public function test_occupied_and_damaged_assets_clear_failed_scan(): void
    {
        app(InboundIntakeService::class)->store(null, $this->data(), $this->admin, (string) Str::uuid());
        $this->second->update(['kondisi' => CageAssetKondisi::RUSAK]);
        foreach ([$this->first->kode, $this->second->kode] as $scan) {
            $this->page()->call('scanCage', $scan)->assertSet('data.cage_asset_kode', null)->assertSet('acceptedCageCode', null)
                ->assertHasFormErrors(['cage_asset_kode']);
        }
        $this->assertDatabaseCount('cages', 1);
    }

    public function test_closed_receipt_retains_exit_message_after_clearing_input(): void
    {
        $cage = app(InboundIntakeService::class)->store(null, $this->data(), $this->admin, (string) Str::uuid());
        $cage->update(['status' => CageStatus::OUT]);
        $this->page()->call('scanCage', $cage->receipt_number)->assertSet('data.cage_asset_kode', null)
            ->assertSee('Stok ini sudah keluar pada')->call('save')->assertSee('Stok ini sudah keluar pada');
        $this->assertDatabaseCount('cages', 1);
    }

    public function test_save_resets_guard_and_next_cage_can_be_scanned_without_duplicate_intake(): void
    {
        $page = $this->page()->call('scanCage', $this->first->kode)->fillForm(['gross_kg' => 120, 'tare_kg' => 20, 'lot_no' => 'LOT-SCAN', 'planned_location_id' => $this->location->id])
            ->call('save')->assertHasNoFormErrors()->assertSet('acceptedCageCode', null)
            ->assertSet('data.cage_asset_kode', null)->assertDispatched('inbound-focus-cage')->assertDispatched('inbound-scan-reset');
        $page->call('scanCage', $this->first->kode)->assertSet('data.cage_asset_kode', null)->assertSee('sedang terisi');
        $page->call('scanCage', $this->second->kode)->assertSet('data.cage_asset_kode', $this->second->kode);
        $this->assertDatabaseCount('cages', 1);
        $this->assertDatabaseCount('stock_movements', 1);
    }

    public function test_failed_save_keeps_guard_until_original_cage_is_saved(): void
    {
        $this->page()->call('scanCage', $this->first->kode)->call('save')->assertHasFormErrors(['gross_kg'])
            ->call('scanCage', $this->second->kode)->assertSet('data.cage_asset_kode', $this->first->kode);
        $this->assertDatabaseCount('cages', 0);
    }

    public static function tareModes(): array
    {
        return ['manual' => [false, null], 'otomatis' => [true, 24]];
    }

    #[DataProvider('tareModes')]
    public function test_continue_uses_current_destination_and_next_asset_tare(bool $automatic, ?int $expectedTare): void
    {
        $this->actingAs(User::factory()->supervisor()->create());
        Setting::current()->update(['auto_fill_tare' => $automatic]);
        $this->second->update(['individual_tare_kg' => 24]);
        $this->actingAs($this->admin);
        $page = $this->page()->fillForm(array_replace($this->data(), ['lot_no' => 'LOT-BERIKUT', 'jumlah_dus' => 4, 'stock_status' => 'Hold']))
            ->call('save')->assertHasNoFormErrors()->assertSet('data.planned_location_id', $this->location->id);
        $savedId = $page->get('lastCageId');
        $alternative = Location::create(['kode' => '1-01-02', 'chamber' => '1', 'baris' => '01', 'kolom' => 2, 'kapasitas' => 3]);
        $this->location->update(['status' => 'blocked']);

        $page->call('scanCage', $this->second->kode)->set('data.tare_kg', 77)->set('data.gross_kg', 133)
            ->call('continueSameGoods', $savedId + 1)->assertReturned(false)->assertSet('data.gross_kg', 133)
            ->call('continueSameGoods', $savedId)->assertReturned(true)->assertSet('acceptedCageCode', null)
            ->assertSet('data.cage_asset_kode', null)->assertSet('data.gross_kg', null)->assertSet('data.tare_kg', null)
            ->assertSet('data.customer_id', $this->customer->id)->assertSet('data.product_id', $this->product->id)
            ->assertSet('data.lot_no', 'LOT-BERIKUT')->assertSet('data.jumlah_dus', 4)->assertSet('data.stock_status', 'Hold')
            ->assertSet('suggestedLocationId', $alternative->id)->assertSet('data.planned_location_id', $alternative->id)
            ->assertDispatched('inbound-scan-reset')->assertNotDispatched('inbound-label-requested');
        Livewire::test(InboundWork::class)->assertSet('data.planned_location_id', $alternative->id)
            ->assertSet('data.tare_kg', null)->assertSet('data.lot_no', 'LOT-BERIKUT');
        $page->call('scanCage', $this->second->barcode)->assertSet('data.tare_kg', $expectedTare)
            ->call('continueSameGoods', $savedId)->assertSet('acceptedCageCode', $this->second->barcode)
            ->set('data.gross_kg', 124);
        if (! $automatic) {
            $page->call('save')->assertHasFormErrors(['tare_kg'])->set('data.tare_kg', 24);
        }
        $page->call('save')->assertHasNoFormErrors();
        $this->assertDatabaseHas('cages', ['cage_asset_id' => $this->second->id, 'tare_kg' => 24, 'net_kg' => 100]);
        $this->assertDatabaseCount('stock_movements', 2);
    }

    public function test_continue_clears_a_destination_when_all_locations_are_unavailable(): void
    {
        $page = $this->page()->fillForm($this->data())->call('save')->assertHasNoFormErrors();
        $this->location->update(['status' => 'blocked']);
        $page->call('continueSameGoods', $page->get('lastCageId'))->assertReturned(true)
            ->assertSet('data.planned_location_id', null)->assertSet('suggestedLocationId', null)
            ->assertSet('destinationRoom', null);
        $this->assertDatabaseCount('cages', 1);
    }

    public function test_explicit_clear_and_new_receipt_release_unsaved_cage_guard(): void
    {
        $page = $this->page()->call('scanCage', $this->first->kode)->call('scanCage', '')->assertSet('acceptedCageCode', null)
            ->call('scanCage', $this->second->kode)->assertSet('acceptedCageCode', $this->second->kode)
            ->call('newReceipt')->assertSet('acceptedCageCode', null);
        $this->assertDatabaseCount('cages', 0);
    }

    public function test_changing_to_untagged_mode_clears_the_tagged_guard(): void
    {
        $this->page()->call('scanCage', $this->first->kode)->fillForm(['untagged_pallet' => true])
            ->assertSet('acceptedCageCode', null)->assertSet('data.cage_asset_kode', null);
    }

    public function test_two_admin_pages_have_separate_scan_guards(): void
    {
        $a = $this->page()->call('scanCage', $this->first->kode);
        $other = User::factory()->admin()->create();
        $this->actingAs($other);
        $b = $this->page()->call('scanCage', $this->second->kode);
        $a->assertSet('acceptedCageCode', $this->first->kode);
        $b->assertSet('acceptedCageCode', $this->second->kode);
        $this->assertDatabaseCount('cages', 0);
    }
}
