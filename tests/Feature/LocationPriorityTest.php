<?php

namespace Tests\Feature;

use App\CageStatus;
use App\Filament\Pages\InboundWork;
use App\Filament\Pages\Pengaturan;
use App\Filament\Resources\CustomerResource\Pages\EditCustomer;
use App\Filament\Resources\ProductResource\Pages\EditProduct;
use App\Models\Cage;
use App\Models\CageAsset;
use App\Models\Customer;
use App\Models\InboundOrder;
use App\Models\Location;
use App\Models\PalletType;
use App\Models\Product;
use App\Models\Setting;
use App\Models\User;
use App\Services\FloorLocationService;
use App\Services\InboundIntakeService;
use App\Services\LocationSuggestionService;
use App\Services\PdaPutawayService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class LocationPriorityTest extends TestCase
{
    use RefreshDatabase;

    private User $supervisor;

    private User $admin;

    private Customer $customer;

    private Product $product;

    private PalletType $pallet;

    private int $sequence = 0;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->admin = User::factory()->admin()->create();
        $this->actingAs($this->supervisor = User::factory()->supervisor()->create());
        $this->customer = Customer::create(['kode' => 'PRIORITY', 'nama' => 'PT Prioritas Lokasi']);
        $this->product = Product::create(['customer_id' => $this->customer->id, 'kode' => 'PRIORITY-A', 'deskripsi' => 'Barang Prioritas', 'uom' => 'dus']);
        $this->pallet = PalletType::create(['nama' => 'Palet Prioritas', 'tare_kg' => 20]);
    }

    private function location(string $room, string $block = 'A', int $lane = 1, int $depth = 1, array $extra = []): Location
    {
        return Location::create(array_replace(['chamber' => $room, 'block' => $block, 'lane' => $lane, 'depth' => $depth,
            'kapasitas' => 10, 'status' => 'normal', 'location_type' => 'floor'], $extra));
    }

    private function rule(string $room, string $size = 'unclassified', string $policy = 'unclassified', array $categories = []): array
    {
        return ['chamber' => $room, 'size' => $size, 'halal_policy' => $policy, 'categories' => $categories];
    }

    private function preview(?Product $product = null): Cage
    {
        return new Cage(['customer_id' => $this->customer->id, 'product_id' => ($product ?? $this->product)->id, 'net_kg' => 100, 'tare_kg' => 20]);
    }

    private function cage(Location $location, ?Product $product = null, bool $pending = false): Cage
    {
        $code = 'PRI-'.++$this->sequence;
        $asset = CageAsset::create(['kode' => $code, 'barcode' => $code, 'pallet_type_id' => $this->pallet->id]);
        $inbound = InboundOrder::create(['customer_id' => $this->customer->id, 'tanggal' => today()]);

        return Cage::create(['cage_asset_id' => $asset->id, 'inbound_id' => $inbound->id, 'customer_id' => $this->customer->id,
            'product_id' => ($product ?? $this->product)->id, 'pallet_type_id' => $this->pallet->id,
            'gross_kg' => 120, 'tare_kg' => 20, 'net_kg' => 100, 'jumlah_dus_awal' => 10, 'jumlah_dus_sisa' => 10,
            'lot_no' => 'PRI', 'tgl_masuk' => today(), 'status' => $pending ? CageStatus::PENDING : CageStatus::STORED,
            'location_id' => $pending ? null : $location->id, 'planned_location_id' => $pending ? $location->id : null,
            'stack_position' => $pending ? null : 1, 'placed_at' => $pending ? null : now()]);
    }

    private function data(Location $location, int $expected = 10): array
    {
        $code = 'PRI-IN-'.++$this->sequence;
        CageAsset::create(['kode' => $code, 'barcode' => $code, 'pallet_type_id' => $this->pallet->id]);

        return ['customer_id' => $this->customer->id, 'product_id' => $this->product->id, 'cage_asset_kode' => $code,
            'gross_kg' => 120, 'tare_kg' => 20, 'jumlah_dus' => 10, 'lot_no' => 'PRI-IN', 'planned_location_id' => $location->id,
            'storage_plans' => [['product_id' => $this->product->id, 'expected_cages' => $expected, 'storage_type' => 'floor']]];
    }

    public function test_zone_is_mandatory_before_size_speed_and_customer_grouping(): void
    {
        $medium = $this->location('1', lane: 9);
        $large = $this->location('5');
        $this->product->update(['storage_category' => 'meat', 'halal_status' => 'halal']);
        $this->customer->update(['outbound_speed' => 'fast']);
        Setting::current()->update(['large_lot_min_cages' => 6, 'room_storage_rules' => [
            $this->rule('1', 'medium', 'halal', ['meat']), $this->rule('5', 'large', 'halal', ['fish']),
        ]]);
        $this->assertSame($medium->id, app(LocationSuggestionService::class)->suggest($this->preview(), 'floor', 10)->id);
        $this->assertFalse(Location::whereKey($large->id)->compatibleWith($this->preview())->exists());
        try {
            app(InboundIntakeService::class)->store(null, $this->data($large), $this->admin, (string) Str::uuid());
            $this->fail('Wrong category room accepted');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('planned_location_id', $e->errors());
        }
        $this->assertDatabaseCount('inbound_orders', 0);
        $this->assertDatabaseCount('cages', 0);
    }

    public function test_pork_requires_an_explicit_separate_room_and_never_uses_halal_or_unconfigured_rooms(): void
    {
        $general = $this->location('1');
        $halal = $this->location('2');
        $pork = $this->location('3');
        $this->product->update(['storage_category' => 'pork']);
        $this->assertSame('non_halal', $this->product->fresh()->halal_status);
        $this->assertNull(app(LocationSuggestionService::class)->suggest($this->preview(), 'floor', 10));
        Setting::current()->update(['room_storage_rules' => [$this->rule('2', policy: 'halal'), $this->rule('3', policy: 'pork')]]);
        $this->assertSame($pork->id, app(LocationSuggestionService::class)->suggest($this->preview(), 'floor', 10)->id);
        foreach ([$general, $halal] as $wrong) {
            Livewire::test(InboundWork::class)->fillForm(['customer_id' => $this->customer->id, 'product_id' => $this->product->id])
                ->call('chooseLocation', $wrong->id)->assertHasErrors(['data.planned_location_id']);
        }
        $cage = app(InboundIntakeService::class)->store(null, $this->data($pork), $this->admin, (string) Str::uuid());
        try {
            app(FloorLocationService::class)->place($cage->id, $general->id, $this->supervisor, 'Alasan tidak boleh melewati zona');
            $this->fail('Manual reason bypassed zoning');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('scannedLocationId', $e->errors());
        }
        $this->assertNull($cage->fresh()->location_id);
    }

    public function test_halal_nonhalal_and_unknown_classifications_have_separate_eligible_rooms(): void
    {
        $halal = $this->location('1');
        $nonhalal = $this->location('2');
        $unknown = $this->location('3');
        Setting::current()->update(['room_storage_rules' => [$this->rule('1', policy: 'halal'), $this->rule('2', policy: 'non_halal')]]);
        foreach (['halal' => $halal, 'non_halal' => $nonhalal, 'unknown' => $unknown] as $status => $expected) {
            $this->product->update(['storage_category' => 'fish', 'halal_status' => $status]);
            $this->assertSame($expected->id, app(LocationSuggestionService::class)->suggest($this->preview(), 'floor')->id);
        }
    }

    public function test_size_precedes_speed_and_customer_block_and_threshold_is_inclusive(): void
    {
        $nearMedium = $this->location('1', lane: 1);
        $farLarge = $this->location('5', lane: 9);
        $this->customer->update(['outbound_speed' => 'fast']);
        Setting::current()->update(['large_lot_min_cages' => 6, 'room_storage_rules' => [
            $this->rule('1', 'medium'), $this->rule('5', 'large'),
        ]]);
        $service = app(LocationSuggestionService::class);
        $this->assertSame($farLarge->id, $service->suggest($this->preview(), 'floor', 6)->id);
        $this->assertSame($nearMedium->id, $service->suggest($this->preview(), 'floor', 5)->id);
        $this->assertSame($nearMedium->id, $service->suggest($this->preview(), 'floor', null)->id);
        Setting::current()->update(['large_lot_min_cages' => null]);
        $this->assertSame($nearMedium->id, $service->suggest($this->preview(), 'floor', 1000)->id);
    }

    public function test_speed_precedes_block_grouping_and_medium_can_group_other_skus_in_the_same_block(): void
    {
        $near = $this->location('5', 'A', 1);
        $far = $this->location('5', 'B', 9);
        $occupied = $this->location('5', 'B', 8);
        $other = Product::create(['customer_id' => $this->customer->id, 'kode' => 'PRIORITY-B', 'deskripsi' => 'Barang lain', 'uom' => 'dus']);
        $this->cage($occupied, $other);
        foreach (['fast' => $near, 'slow' => $far, 'medium' => $far] as $speed => $expected) {
            $this->customer->update(['outbound_speed' => $speed]);
            $this->assertSame($expected->id, app(LocationSuggestionService::class)->suggest($this->preview(), 'floor')->id);
        }
    }

    public function test_pending_inbound_reservations_also_group_customer_blocks_without_mixing_lanes(): void
    {
        $this->location('5', 'A', 1);
        $sameBlock = $this->location('5', 'B', 2);
        $reserved = $this->location('5', 'B', 1);
        $other = Product::create(['customer_id' => $this->customer->id, 'kode' => 'PRIORITY-B', 'deskripsi' => 'Barang lain', 'uom' => 'dus']);
        $this->cage($reserved, $other, pending: true);
        $this->assertSame($sameBlock->id, app(LocationSuggestionService::class)->suggest($this->preview(), 'floor')->id);
        $this->assertFalse(Location::whereKey($reserved->id)->compatibleWith($this->preview())->exists());
    }

    public function test_suggestion_still_fills_back_first_and_skips_occupied_front_blocking_access(): void
    {
        $front = $this->location('5');
        $back = $this->location('5', depth: 2);
        $this->assertSame($back->id, app(LocationSuggestionService::class)->suggest($this->preview(), 'floor')->id);
        $this->cage($front);
        $this->assertSame($front->id, app(LocationSuggestionService::class)->suggest($this->preview(), 'floor')->id);
    }

    public function test_room_size_uses_estimate_for_this_arrival_and_never_reassigns_a_printed_destination(): void
    {
        $medium = $this->location('1');
        $large = $this->location('5');
        Setting::current()->update(['large_lot_min_cages' => 6, 'room_storage_rules' => [$this->rule('1', 'medium'), $this->rule('5', 'large')]]);
        $cage = app(InboundIntakeService::class)->store(null, $this->data($medium, 7), $this->admin, (string) Str::uuid());
        $service = app(LocationSuggestionService::class);
        $this->assertSame($medium->id, $service->suggest($cage)->id);
        $cage->planned_location_id = null;
        $this->assertSame($large->id, $service->suggest($cage)->id);
        $this->assertSame(1, $cage->inboundOrder->cages()->count());
    }

    public function test_incompatible_existing_or_reserved_stock_prevents_reclassifying_a_room(): void
    {
        $location = $this->location('1');
        $cage = $this->cage($location, pending: true);
        $page = Livewire::test(Pengaturan::class)->fillForm(['room_storage_rules' => [$this->rule('1', policy: 'halal')]])
            ->call('save')->assertHasFormErrors(['room_storage_rules']);
        $this->assertEmpty(Setting::current()->room_storage_rules);
        $this->product->update(['halal_status' => 'halal']);
        $page->fillForm(['room_storage_rules' => [$this->rule('1', policy: 'halal')]])->call('save')->assertHasNoFormErrors();
        $this->assertSame('halal', Setting::current()->room_storage_rules[0]['halal_policy']);
        $this->assertSame($location->id, $cage->fresh()->planned_location_id);
    }

    public function test_corrected_product_classification_blocks_a_room_for_other_incompatible_incoming_stock(): void
    {
        $occupied = $this->location('1');
        $safe = $this->location('2');
        $other = Product::create(['customer_id' => $this->customer->id, 'kode' => 'PRIORITY-B', 'deskripsi' => 'Barang lain', 'uom' => 'dus']);
        $this->cage($occupied, $other, pending: true);
        $other->update(['storage_category' => 'pork']);
        $this->assertSame($safe->id, app(LocationSuggestionService::class)->suggest($this->preview(), 'floor')->id);
        $this->assertFalse(Location::whereKey($occupied->id)->compatibleWith($this->preview())->exists());
    }

    public function test_invalid_room_rules_and_product_halal_contradictions_are_rejected(): void
    {
        $this->location('1');
        $invalid = [
            [$this->rule('1'), $this->rule('1')], [$this->rule('999')],
            [$this->rule('1', policy: 'halal', categories: ['pork'])],
            [$this->rule('1', policy: 'pork', categories: ['meat'])],
        ];
        foreach ($invalid as $rules) {
            try {
                Setting::current()->update(['room_storage_rules' => $rules]);
                $this->fail('Invalid room configuration accepted');
            } catch (ValidationException $e) {
                $this->assertStringContainsString('room_storage_rules', array_key_first($e->errors()));
            }
        }
        try {
            $this->product->update(['storage_category' => 'pork', 'halal_status' => 'halal']);
            $this->fail('Pork halal contradiction accepted');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('halal_status', $e->errors());
        }
        $this->assertSame('unknown', $this->product->fresh()->halal_status);
    }

    public function test_master_product_ui_and_supervisor_customer_speed_are_saved_with_admin_speed_protected(): void
    {
        Livewire::test(EditProduct::class, ['record' => $this->product->id])->fillForm(['storage_category' => 'fish', 'halal_status' => 'halal'])
            ->call('save')->assertHasNoFormErrors();
        $this->assertSame('fish', $this->product->fresh()->storage_category);
        Livewire::test(EditCustomer::class, ['record' => $this->customer->id])->fillForm(['outbound_speed' => 'fast'])->call('save')->assertHasNoFormErrors();
        $this->assertSame('fast', $this->customer->fresh()->outbound_speed);
        $this->assertDatabaseHas('activity_logs', ['aksi' => 'customer.outbound_speed', 'record_id' => $this->customer->id]);
        $this->actingAs($this->admin);
        Livewire::test(EditCustomer::class, ['record' => $this->customer->id])->fillForm(['outbound_speed' => 'slow'])->call('save')->assertHasNoFormErrors();
        $this->assertSame('fast', $this->customer->fresh()->outbound_speed);
        try {
            $this->customer->fresh()->update(['outbound_speed' => 'slow']);
            $this->fail('Admin bypassed speed permission');
        } catch (HttpException $e) {
            $this->assertSame(403, $e->getStatusCode());
        }
    }

    public function test_supervisor_can_leave_large_lot_threshold_empty_and_invalid_limits_are_rejected(): void
    {
        $this->location('1');
        $this->assertNull(Setting::current()->large_lot_min_cages);
        $page = Livewire::test(Pengaturan::class)->fillForm(['large_lot_min_cages' => 6, 'room_storage_rules' => [$this->rule('1', 'large')]])
            ->call('save')->assertHasNoFormErrors();
        $this->assertSame(6, Setting::current()->large_lot_min_cages);
        $page->fillForm(['large_lot_min_cages' => null])->call('save')->assertHasNoFormErrors();
        foreach ([0, -1, 1.5, 100001] as $invalid) {
            $page->fillForm(['large_lot_min_cages' => $invalid])->call('save')->assertHasFormErrors(['large_lot_min_cages']);
        }
        $this->assertNull(Setting::current()->large_lot_min_cages);
    }

    public function test_offline_sync_rechecks_zoning_and_keeps_the_claim_on_rejection(): void
    {
        $this->travelTo(now()->startOfSecond());
        $location = $this->location('1');
        $cage = $this->cage($location, pending: true);
        $driver = User::factory()->forkliftDriver()->create(['forklift_zone' => 'room']);
        $device = (string) Str::uuid();
        $service = app(PdaPutawayService::class);
        $claim = $service->claim($cage, $driver, $device);
        $this->product->update(['storage_category' => 'pork']);
        try {
            $service->synchronize($cage, $driver, ['event_id' => (string) Str::uuid(), 'device_id' => $device,
                'claim_token' => $claim['claim_token'], 'location_id' => $location->id, 'location_code' => $location->kode,
                'barcode' => $cage->barcode, 'occurred_at' => now()->toISOString()]);
            $this->fail('Offline sync bypassed current zoning');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('scannedLocationId', $e->errors());
        }
        $this->assertSame($claim['claim_token'], $cage->fresh()->putaway_claim_token);
        $this->assertNull($cage->fresh()->location_id);
        $this->assertDatabaseCount('putaway_events', 0);
    }

    public function test_invalid_classification_and_room_rules_show_errors_on_the_actual_form_fields(): void
    {
        $this->location('1');
        Livewire::test(EditProduct::class, ['record' => $this->product->id])
            ->fillForm(['storage_category' => 'pork', 'halal_status' => 'halal'])
            ->call('save')->assertHasFormErrors(['halal_status']);
        $page = Livewire::test(Pengaturan::class)->fillForm(['room_storage_rules' => [$this->rule('1', policy: 'halal', categories: ['pork'])]]);
        $key = array_key_first($page->get('data.room_storage_rules'));
        $page->call('save')->assertHasErrors(['data.room_storage_rules.'.$key.'.categories']);
    }
}
