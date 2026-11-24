<?php

namespace Tests\Feature;

use App\CageStatus;
use App\Filament\Pages\InboundWork;
use App\Models\Cage;
use App\Models\CageAsset;
use App\Models\Customer;
use App\Models\InboundOrder;
use App\Models\Location;
use App\Models\PalletType;
use App\Models\Product;
use App\Models\Setting;
use App\Models\StockMovement;
use App\Models\User;
use App\Services\FloorLaneService;
use App\Services\PdaPutawayService;
use App\Services\TemporarySkuService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\TestCase;

class TemporarySkuDestinationTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private Customer $customer;

    private Product $temporary;

    private Product $real;

    private Location $old;

    private Location $safe;

    private int $sequence = 0;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->actingAs($supervisor = User::factory()->supervisor()->create());
        $this->old = Location::create(['kode' => '4-01-01', 'chamber' => '4', 'baris' => '01', 'kolom' => 1, 'kapasitas' => 10, 'status' => 'normal']);
        $this->safe = Location::create(['kode' => '1-01-01', 'chamber' => '1', 'baris' => '01', 'kolom' => 1, 'kapasitas' => 10, 'status' => 'normal']);
        Setting::current()->update(['room_storage_rules' => [
            ['chamber' => '4', 'size' => 'medium', 'halal_policy' => 'unclassified', 'categories' => []],
            ['chamber' => '1', 'size' => 'large', 'halal_policy' => 'halal', 'categories' => ['poultry']],
        ]]);
        $this->actingAs($this->admin = User::factory()->admin()->create());
        $this->customer = Customer::create(['kode' => 'SKU-DEST', 'nama' => 'PT Tujuan SKU']);
        $this->temporary = app(TemporarySkuService::class)->forCustomer($this->customer->id, $this->admin);
        $this->real = Product::create(['customer_id' => $this->customer->id, 'kode' => 'AYM', 'deskripsi' => 'Ayam', 'uom' => 'kg', 'storage_category' => 'poultry', 'halal_status' => 'halal']);
    }

    private function cage(?Product $product = null, ?Location $location = null): Cage
    {
        $product ??= $this->temporary;
        $location ??= $this->old;
        $n = ++$this->sequence;
        $type = PalletType::firstOrCreate(['nama' => 'Palet Tujuan SKU'], ['tare_kg' => 15]);
        $asset = CageAsset::create(['kode' => 'DEST-'.$n, 'barcode' => 'DEST-'.$n, 'pallet_type_id' => $type->id]);
        $order = InboundOrder::create(['customer_id' => $product->customer_id, 'tanggal' => today()]);
        $cage = Cage::create(['cage_asset_id' => $asset->id, 'customer_id' => $product->customer_id, 'product_id' => $product->id,
            'inbound_id' => $order->id, 'pallet_type_id' => $type->id, 'gross_kg' => 80, 'tare_kg' => 15, 'net_kg' => 65,
            'lot_no' => 'DEST-'.$n, 'tgl_masuk' => today(), 'status' => CageStatus::PENDING,
            'planned_location_id' => $location->id, 'planned_location_code' => $location->kode]);
        StockMovement::create(['cage_id' => $cage->id, 'tipe' => 'IN', 'net_kg' => 65, 'tanggal' => today(), 'ref_type' => InboundOrder::class, 'ref_id' => $order->id]);

        return $cage;
    }

    public function test_completion_retargets_halal_stock_and_leaves_old_room_available_for_unknown_stock(): void
    {
        $cage = $this->cage();
        $otherCustomer = Customer::create(['kode' => 'OTHER-DEST', 'nama' => 'PT Barang Belum Diklasifikasi']);
        $unknown = Product::create(['customer_id' => $otherCustomer->id, 'kode' => 'ST', 'deskripsi' => 'Sotong', 'uom' => 'kg']);
        $otherLocation = Location::create(['kode' => '4-01-02', 'chamber' => '4', 'baris' => '01', 'kolom' => 2, 'kapasitas' => 10]);
        $other = $this->cage($unknown, $otherLocation);
        $receipt = $cage->receipt_number;
        $result = app(TemporarySkuService::class)->complete($cage, $this->real->id, $this->admin);
        $this->assertSame($this->safe->id, $result->planned_location_id);
        $this->assertSame($this->real->id, $result->product_id);
        $this->assertSame($receipt, $result->receipt_number);
        $this->assertSame('65.00', $result->net_kg);
        $this->assertSame('15.00', $result->tare_kg);
        $this->assertSame(CageStatus::PENDING, $result->status);
        $this->assertNull($result->location_id);
        app(FloorLaneService::class)->assertDestination($otherLocation, $other->fresh(), 'location_id');
        $this->assertDatabaseCount('stock_movements', 2);
        $this->assertDatabaseHas('activity_logs', ['aksi' => 'inbound.lengkapi_sku', 'record_id' => $cage->id]);
        $this->assertDatabaseHas('activity_logs', ['aksi' => 'inbound.tujuan', 'record_id' => $cage->id]);
    }

    public function test_compatible_destination_is_preserved(): void
    {
        $this->real->update(['storage_category' => null, 'halal_status' => 'unknown']);
        $result = app(TemporarySkuService::class)->complete($this->cage(), $this->real->id, $this->admin);
        $this->assertSame($this->old->id, $result->planned_location_id);
    }

    public function test_no_compatible_destination_rolls_back_sku_and_original_reservation(): void
    {
        $cage = $this->cage();
        $before = $cage->fresh()->getAttributes();
        $this->safe->update(['status' => 'blocked']);
        try {
            app(TemporarySkuService::class)->complete($cage, $this->real->id, $this->admin);
            $this->fail('Incompatible SKU was saved');
        } catch (ValidationException $error) {
            $this->assertArrayHasKey('product_id', $error->errors());
            $this->assertSame($before, $cage->fresh()->getAttributes());
            $this->assertDatabaseMissing('activity_logs', ['aksi' => 'inbound.lengkapi_sku', 'record_id' => $cage->id]);
        }
    }

    public function test_prepared_offline_task_cannot_have_its_sku_or_destination_changed(): void
    {
        $cage = $this->cage();
        $driver = User::factory()->forkliftDriver()->create(['forklift_zone' => 'room']);
        app(PdaPutawayService::class)->claim($cage, $driver, (string) Str::uuid());
        $before = $cage->fresh()->getAttributes();
        try {
            app(TemporarySkuService::class)->complete($cage, $this->real->id, $this->admin);
            $this->fail('Claimed SKU was changed');
        } catch (ValidationException $error) {
            $this->assertStringContainsString('Forklift', $error->errors()['product_id'][0]);
            $this->assertSame($before, $cage->fresh()->getAttributes());
        }
    }

    public function test_already_stored_stock_is_not_moved_automatically_into_a_different_zone(): void
    {
        $cage = $this->cage();
        $cage->update(['status' => CageStatus::STORED, 'location_id' => $this->old->id, 'stack_position' => 1]);
        $before = $cage->fresh()->getAttributes();
        try {
            app(TemporarySkuService::class)->complete($cage, $this->real->id, $this->admin);
            $this->fail('Stored SKU changed to an incompatible zone');
        } catch (ValidationException) {
            $this->assertSame($before, $cage->fresh()->getAttributes());
        }
    }

    public function test_compatible_stored_stock_can_be_completed_even_when_its_position_is_full(): void
    {
        $this->real->update(['storage_category' => null, 'halal_status' => 'unknown']);
        Setting::current()->update(['max_stack_height' => 1]);
        $cage = $this->cage();
        $cage->update(['status' => CageStatus::STORED, 'location_id' => $this->old->id, 'stack_position' => 1]);
        $result = app(TemporarySkuService::class)->complete($cage, $this->real->id, $this->admin);
        $this->assertSame($this->old->id, $result->location_id);
        $this->assertSame(1, $result->stack_position);
    }

    public function test_recheck_repairs_previous_completion_without_touching_another_claim_or_stock(): void
    {
        $cage = $this->cage();
        $otherLocation = Location::create(['kode' => '4-01-02', 'chamber' => '4', 'baris' => '01', 'kolom' => 2, 'kapasitas' => 10]);
        $other = $this->cage(location: $otherLocation);
        $driver = User::factory()->forkliftDriver()->create(['forklift_zone' => 'room']);
        app(PdaPutawayService::class)->claim($other, $driver, (string) Str::uuid());
        $claim = $other->fresh()->getAttributes();
        // Reproduce the old completed-SKU / stale-destination state.
        $cage->update(['product_id' => $this->real->id]);
        $service = app(TemporarySkuService::class);
        $result = $service->recheckPendingDestination($cage->fresh(), $this->admin);
        $this->assertSame($this->safe->id, $result->planned_location_id);
        $again = $service->recheckPendingDestination($result, $this->admin);
        $this->assertSame($result->getAttributes(), $again->getAttributes());
        $this->assertSame($claim, $other->fresh()->getAttributes());
        $this->assertDatabaseCount('stock_movements', 2);
    }

    public function test_completion_modal_shows_new_destination_and_a_link_to_reprint(): void
    {
        $cage = $this->cage();
        Livewire::withQueryParams(['order' => $cage->inbound_id])->test(InboundWork::class)
            ->callAction('completeSku', data: ['product_id' => $this->real->id], arguments: ['cage' => $cage->id])
            ->assertHasNoActionErrors();
        $notice = collect(session('filament.notifications'))->last();
        $this->assertSame('SKU cage sudah dilengkapi', $notice['title']);
        $this->assertStringContainsString('1-01-01', $notice['body']);
        $this->assertSame(route('inbound-cages.label', $cage), $notice['actions'][0]['url']);
    }

    public function test_completing_an_unknown_sku_as_cartons_records_the_count_on_the_original_receipt(): void
    {
        $cage = $this->cage();
        $this->real->update(['uom' => 'dus']);
        $page = Livewire::withQueryParams(['order' => $cage->inbound_id])->test(InboundWork::class);
        $page->mountAction('completeSku', ['cage' => $cage->id])
            ->setActionData(['product_id' => $this->real->id])
            ->callMountedAction()->assertHasActionErrors(['jumlah_dus']);
        $this->assertSame($this->temporary->id, $cage->fresh()->product_id);
        $this->assertNull($cage->stockMovements()->sole()->dus);

        $page->setActionData(['product_id' => $this->real->id, 'jumlah_dus' => 5])
            ->callMountedAction()->assertHasNoActionErrors();
        $cage->refresh();
        $this->assertSame($this->real->id, $cage->product_id);
        $this->assertEquals(5, $cage->jumlah_dus_awal);
        $this->assertEquals(5, $cage->jumlah_dus_sisa);
        $this->assertEquals(5, $cage->stockMovements()->sole()->dus);
        $this->assertSame('65.00', $cage->net_kg);
    }
}
