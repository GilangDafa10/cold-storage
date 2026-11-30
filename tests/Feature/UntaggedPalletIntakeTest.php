<?php

namespace Tests\Feature;

use App\CageStatus;
use App\Filament\Pages\InboundWork;
use App\Models\Cage;
use App\Models\CageAsset;
use App\Models\Customer;
use App\Models\Location;
use App\Models\PalletType;
use App\Models\Product;
use App\Models\Setting;
use App\Models\User;
use App\Services\AdminDockService;
use App\Services\CageAssetIdGenerator;
use App\Services\CageLookupService;
use App\Services\FloorLocationService;
use App\Services\InboundIntakeService;
use App\Services\OutboundDispatchService;
use App\Services\PdaPutawayService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\TestCase;

class UntaggedPalletIntakeTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private Customer $customer;

    private Product $product;

    private PalletType $pallet;

    private Location $location;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->travelTo(now()->startOfSecond());
        $this->actingAs($this->admin = User::factory()->admin()->create());
        $this->customer = Customer::create(['kode' => 'UNTAGGED', 'nama' => 'PT Palet Polos']);
        $this->product = Product::create(['customer_id' => $this->customer->id, 'kode' => 'PAL-SKU', 'deskripsi' => 'Barang palet', 'uom' => 'dus']);
        $this->pallet = PalletType::create(['nama' => 'Palet tanpa kode huruf lama', 'asset_code_prefix' => 'P', 'tare_kg' => 20]);
        $this->location = Location::create(['kode' => '1-01-01', 'chamber' => '1', 'baris' => '01', 'kolom' => 1, 'kapasitas' => 20]);
    }

    private function data(array $extra = []): array
    {
        return array_replace(['customer_id' => $this->customer->id, 'product_id' => $this->product->id,
            'untagged_pallet' => true, 'untagged_pallet_type_id' => $this->pallet->id, 'untagged_owner' => 'customer',
            'gross_kg' => 120, 'tare_kg' => 20, 'jumlah_dus' => 10, 'lot_no' => 'PAL-LOT', 'planned_location_id' => $this->location->id], $extra);
    }

    private function intake(array $extra = [], ?string $token = null, ?int $orderId = null): Cage
    {
        return app(InboundIntakeService::class)->store($orderId, $this->data($extra), $this->admin, $token ?? (string) Str::uuid());
    }

    public function test_intake_creates_customer_owned_pallet_number_and_one_stock_movement(): void
    {
        $cage = $this->intake();
        $this->assertSame('P00001', $cage->cage_id);
        $this->assertSame('P00001', $cage->barcode);
        $this->assertTrue($cage->cageAsset->is_untagged_pallet);
        $this->assertSame($this->customer->id, $cage->cageAsset->owner_customer_id);
        $this->assertSame($this->pallet->id, $cage->pallet_type_id);
        $this->assertSame('20.00', $cage->tare_kg);
        $this->assertSame('100.00', $cage->net_kg);
        $this->assertSame(CageStatus::PENDING, $cage->status);
        $this->assertDatabaseCount('cage_assets', 1);
        $this->assertDatabaseCount('stock_movements', 1);
        $this->assertDatabaseHas('activity_logs', ['aksi' => 'inbound.palet_tanpa_tag', 'record_id' => $cage->cage_asset_id]);
        $this->assertSame($cage->id, app(CageLookupService::class)->resolveActiveCage('P00001')->id);
    }

    public function test_kent_owner_and_actual_empty_pallet_tare_can_be_selected(): void
    {
        $cage = $this->intake(['untagged_owner' => 'kent', 'tare_kg' => 17.5]);
        $this->assertNull($cage->cageAsset->owner_customer_id);
        $this->assertSame('17.50', $cage->tare_kg);
        $this->assertSame('102.50', $cage->net_kg);
        $this->assertDatabaseHas('activity_logs', ['aksi' => 'inbound.ubah_tare', 'record_id' => $cage->id]);
    }

    public function test_sequence_is_shared_across_customers_and_existing_receipts(): void
    {
        $first = $this->intake();
        $other = Customer::create(['kode' => 'SECOND', 'nama' => 'PT Palet Kedua']);
        $sku = Product::create(['customer_id' => $other->id, 'kode' => 'SECOND-SKU', 'deskripsi' => 'Produk kedua', 'uom' => 'dus']);
        $second = $this->intake(['customer_id' => $other->id, 'product_id' => $sku->id]);
        $third = $this->intake(orderId: $first->inbound_id);
        $this->assertSame(['P00001', 'P00002', 'P00003'], [$first->cage_id, $second->cage_id, $third->cage_id]);
        $this->assertSame($other->id, $second->cageAsset->owner_customer_id);
        $this->assertSame($first->inbound_id, $third->inbound_id);
    }

    public function test_sequence_skips_existing_fixed_codes_and_barcodes_and_does_not_reuse_deleted_numbers(): void
    {
        CageAsset::create(['kode' => 'P00001', 'barcode' => 'EXTERNAL-1', 'pallet_type_id' => $this->pallet->id]);
        CageAsset::create(['kode' => 'EXTERNAL-2', 'barcode' => 'P00002', 'pallet_type_id' => $this->pallet->id]);
        $asset = app(CageAssetIdGenerator::class)->generateUntaggedPallet($this->pallet, $this->customer->id);
        $this->assertSame('P00003', $asset->kode);
        $asset->delete();
        $this->assertSame('P00004', $this->intake()->cage_id);
    }

    public function test_same_intake_token_retries_without_creating_another_number_or_movement(): void
    {
        $token = (string) Str::uuid();
        $first = $this->intake(token: $token);
        $this->assertSame($first->id, $this->intake(token: $token)->id);
        $this->assertDatabaseCount('cage_assets', 1);
        $this->assertDatabaseCount('cages', 1);
        $this->assertDatabaseCount('stock_movements', 1);
        $this->assertSame(1, (int) DB::table('asset_number_sequences')->where('prefix', 'P')->value('last_number'));
        try {
            $this->intake(['untagged_owner' => 'kent'], $token);
            $this->fail('Same token accepted with different owner');
        } catch (ValidationException $error) {
            $this->assertArrayHasKey('cage_asset_kode', $error->errors());
        }
        $this->assertDatabaseCount('cage_assets', 1);
    }

    public function test_invalid_pallet_quantity_weight_or_conflicting_fixed_tag_does_not_allocate_a_number(): void
    {
        foreach ([['untagged_pallet_type_id' => null], ['untagged_pallet_type_id' => 99999], ['untagged_owner' => 'other'],
            ['cage_asset_kode' => 'ALREADY-TAGGED'], ['gross_kg' => 10], ['jumlah_dus' => 0]] as $extra) {
            try {
                $this->intake($extra);
                $this->fail('Invalid untagged pallet was saved');
            } catch (ValidationException) {
                $this->assertDatabaseCount('cage_assets', 0);
                $this->assertDatabaseCount('cages', 0);
                $this->assertDatabaseCount('inbound_orders', 0);
                $this->assertSame(0, (int) DB::table('asset_number_sequences')->where('prefix', 'P')->value('last_number'));
            }
        }
        $this->assertSame('P00001', $this->intake()->cage_id);
    }

    public function test_failure_after_number_generation_rolls_back_asset_counter_order_and_stock(): void
    {
        $this->actingAs(User::factory()->supervisor()->create());
        config(['app.rack_storage_enabled' => true]);
        $rack = Location::create(['chamber' => '2', 'rack_code' => 'A', 'rack_column' => 1, 'rack_level' => 1,
            'location_type' => 'rack', 'kapasitas' => 1, 'status' => 'normal', 'max_weight_kg' => 50]);
        try {
            $this->intake(['planned_location_id' => $rack->id]);
            $this->fail('Overweight pallet accepted by rack');
        } catch (ValidationException $error) {
            $this->assertArrayHasKey('planned_location_id', $error->errors());
        }
        foreach (['cage_assets', 'cages', 'stock_movements', 'inbound_orders'] as $table) {
            $this->assertDatabaseCount($table, 0);
        }
        $this->assertSame(0, (int) DB::table('asset_number_sequences')->where('prefix', 'P')->value('last_number'));
        $this->assertSame('P00001', $this->intake()->cage_id);
    }

    public function test_sequence_exhaustion_fails_without_extra_assets_or_transactions(): void
    {
        DB::table('asset_number_sequences')->where('prefix', 'P')->update(['last_number' => 99998]);
        $this->assertSame('P99999', $this->intake()->cage_id);
        try {
            $this->intake();
            $this->fail('Pallet identity exceeded five digits');
        } catch (ValidationException $error) {
            $this->assertArrayHasKey('pallet_type_id', $error->errors());
        }
        $this->assertDatabaseCount('cage_assets', 1);
        $this->assertDatabaseCount('cages', 1);
    }

    public function test_untagged_pallet_always_prints_two_identical_thermal_labels_in_html_and_pdf(): void
    {
        Setting::current()->update(['copies_inbound_label' => 1]);
        $cage = $this->intake();
        $before = $cage->fresh()->getRawOriginal();
        $html = $this->get(route('inbound-cages.label', $cage))->assertOk()->getContent();
        $this->assertSame(2, substr_count($html, 'data-label-copy='));
        $this->assertSame(2, substr_count($html, 'alt="Barcode penerimaan '.$cage->receipt_number.'"'));
        preg_match_all('/<article class="thermal-label"[^>]*>(.*?)<\/article>/s', $html, $labels);
        $this->assertSame($labels[1][0], $labels[1][1]);
        $pdf = $this->get(route('inbound-cages.label', ['cage' => $cage, 'download' => 1]))->assertOk()->getContent();
        $this->assertSame(2, preg_match_all('#/Type\s*/Page[^s]#', $pdf));
        $this->assertSame($before, $cage->fresh()->getRawOriginal());
        $this->assertDatabaseCount('stock_movements', 1);
    }

    public function test_master_asset_reprints_two_permanent_tags_for_generated_pallets_only(): void
    {
        $cage = $this->intake();
        $pdf = $this->get(route('cage-assets.label', $cage->cageAsset))->assertOk()->getContent();
        $this->assertSame(2, preg_match_all('#/Type\s*/Page[^s]#', $pdf));
        $this->get(route('cage-assets.label', ['cageAsset' => $cage->cageAsset, 'preview' => 1]))->assertOk()
            ->assertSee('P00001');
        $asset = CageAsset::create(['kode' => 'FIXED', 'barcode' => 'FIXED', 'pallet_type_id' => $this->pallet->id]);
        $pdf = $this->get(route('cage-assets.label', $asset))->assertOk()->getContent();
        $this->assertSame(1, preg_match_all('#/Type\s*/Page[^s]#', $pdf));
    }

    public function test_inbound_preview_does_not_reserve_a_number_and_save_keeps_mode_for_next_pallet(): void
    {
        Setting::current()->update(['auto_fill_tare' => true]);
        $page = Livewire::test(InboundWork::class)->fillForm($this->data())
            ->assertSee('Nomor dibuat saat simpan')->assertSee('2 label per palet');
        $this->assertDatabaseCount('cage_assets', 0);
        $this->assertSame(0, (int) DB::table('asset_number_sequences')->where('prefix', 'P')->value('last_number'));
        $page->call('save')->assertHasNoFormErrors()->assertDispatched('inbound-label-requested')
            ->assertSet('data.untagged_pallet', true)->assertSet('data.untagged_pallet_type_id', $this->pallet->id);
        $page->assertSet('data.tare_kg', 20)->call('continueSameGoods', $page->get('lastCageId'))->assertReturned(true)
            ->assertSet('data.untagged_pallet', true)->assertSet('data.untagged_pallet_type_id', $this->pallet->id)
            ->assertSet('data.untagged_owner', 'customer')->assertSet('data.tare_kg', null)->assertSet('data.gross_kg', null);
        $this->assertSame('P00001', Cage::sole()->cage_id);
        $page->fillForm(['gross_kg' => 120, 'tare_kg' => 20, 'jumlah_dus' => 10, 'lot_no' => 'PAL-LOT-2', 'planned_location_id' => $this->location->id])
            ->call('save')->assertHasNoFormErrors();
        $this->assertSame(['P00001', 'P00002'], CageAsset::orderBy('id')->pluck('kode')->all());
        $this->assertDatabaseCount('inbound_orders', 1);
    }

    public function test_untagged_form_validates_type_without_requiring_a_barcode(): void
    {
        Livewire::test(InboundWork::class)->fillForm($this->data(['untagged_pallet_type_id' => null]))->call('save')
            ->assertHasFormErrors(['untagged_pallet_type_id'])->assertHasNoFormErrors(['cage_asset_kode']);
        $this->assertDatabaseCount('cage_assets', 0);
    }

    public function test_untagged_mode_draft_retains_inputs_without_creating_an_asset(): void
    {
        Livewire::test(InboundWork::class)->fillForm($this->data())->set('data.gross_kg', 121);
        Livewire::test(InboundWork::class)->assertSet('data.untagged_pallet', true)
            ->assertSet('data.untagged_pallet_type_id', $this->pallet->id)->assertSet('data.gross_kg', 121);
        $this->assertDatabaseCount('cage_assets', 0);
    }

    public function test_partial_pick_return_and_offline_sync_keep_the_same_generated_identity(): void
    {
        $cage = $this->intake();
        $original = $cage->only(['cage_asset_id', 'tgl_masuk', 'lot_no']);
        app(FloorLocationService::class)->place($cage->id, $this->location->id, $this->admin);
        $order = app(OutboundDispatchService::class)->save(null, ['customer_id' => $this->customer->id, 'tujuan' => 'Karawang',
            'no_kendaraan' => 'B-1234-TEST', 'lines' => [['product_id' => $this->product->id, 'qty_diminta' => 2, 'uom' => 'dus']]],
            $this->admin, (string) Str::uuid());
        $pick = $order->picks()->sole();
        app(AdminDockService::class)->weigh($pick, 2, 100, $cage->barcode, null, $this->admin);
        $driver = User::factory()->create(['role' => 'forklift_driver', 'forklift_zone' => 'room']);
        $this->actingAs($driver);
        $device = (string) Str::uuid();
        $claim = app(PdaPutawayService::class)->claim($cage, $driver, $device);
        $this->assertSame('P00001', $claim['barcode']);
        $event = ['event_id' => (string) Str::uuid(), 'cage_id' => $cage->id, 'device_id' => $device,
            'claim_token' => $claim['claim_token'], 'location_id' => $claim['location_id'], 'location_code' => $claim['location'],
            'barcode' => 'P00001', 'occurred_at' => now()->toISOString()];
        $this->travel(1)->hours();
        $this->postJson('/cold-storage/pda/api/putaway-sync', $event)->assertOk();
        $this->postJson('/cold-storage/pda/api/putaway-sync', $event)->assertOk();
        $fresh = $cage->fresh();
        $this->assertEquals($original, $fresh->only(array_keys($original)));
        $this->assertSame('P00001', $fresh->barcode);
        $this->assertSame(8, $fresh->jumlah_dus_sisa);
        $this->assertSame('80.00', $fresh->net_kg);
        $this->assertSame(CageStatus::PARTIAL, $fresh->status);
        $this->assertDatabaseCount('cage_assets', 1);
        $this->assertDatabaseCount('stock_movements', 2);
    }

    public function test_scanning_a_previously_generated_pallet_does_not_generate_a_new_identity(): void
    {
        $first = $this->intake();
        $first->update(['status' => CageStatus::OUT]);
        $next = $this->intake(['untagged_pallet' => false, 'untagged_pallet_type_id' => null, 'cage_asset_kode' => $first->barcode]);
        $this->assertSame($first->cage_asset_id, $next->cage_asset_id);
        $this->assertSame('P00001', $next->cage_id);
        $this->assertSame(2, $next->cageAsset->inboundLabelCopies());
        $this->assertDatabaseCount('cage_assets', 1);
    }
}
