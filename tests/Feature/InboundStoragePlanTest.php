<?php

namespace Tests\Feature;

use App\Filament\Pages\InboundWork;
use App\Filament\Pages\Pengaturan;
use App\Models\ActivityLog;
use App\Models\Cage;
use App\Models\CageAsset;
use App\Models\Customer;
use App\Models\Location;
use App\Models\PalletType;
use App\Models\Product;
use App\Models\Setting;
use App\Models\User;
use App\Services\InboundIntakeService;
use App\Services\InboundStoragePlanService;
use App\Services\LocationSuggestionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class InboundStoragePlanTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $supervisor;

    private Customer $customer;

    private array $products;

    private PalletType $pallet;

    private Location $floor;

    private int $sequence = 0;

    protected function setUp(): void
    {
        parent::setUp();
        config(['app.rack_storage_enabled' => true]);
        $this->withoutVite();
        $this->supervisor = User::factory()->supervisor()->create();
        $this->actingAs($this->admin = User::factory()->admin()->create());
        $this->customer = Customer::create(['kode' => 'PLAN', 'nama' => 'PT Perkiraan Cage']);
        foreach (['A', 'B', 'C'] as $code) {
            $this->products[] = Product::create(['customer_id' => $this->customer->id, 'kode' => 'PLAN-'.$code, 'deskripsi' => 'Barang '.$code, 'uom' => 'dus']);
        }
        $this->pallet = PalletType::create(['nama' => 'Palet Perkiraan', 'tare_kg' => 20]);
        $this->floor = Location::create(['kode' => '1-01-01', 'chamber' => '1', 'baris' => '01', 'kolom' => 1, 'kapasitas' => 20, 'status' => 'normal']);
    }

    private function plans(): array
    {
        return array_map(fn ($product, $qty) => ['product_id' => $product->id, 'expected_cages' => $qty, 'storage_type' => 'auto'], $this->products, [7, 2, 1]);
    }

    private function rack(array $extra = []): Location
    {
        $this->actingAs($this->supervisor);
        $rack = Location::create(array_replace(['chamber' => '3', 'rack_code' => 'A', 'rack_column' => 1, 'rack_level' => 1,
            'location_type' => 'rack', 'kapasitas' => 1, 'max_weight_kg' => 200, 'status' => 'normal'], $extra));
        $this->actingAs($this->admin);

        return $rack;
    }

    private function data(array $extra = []): array
    {
        $code = 'PLAN-'.++$this->sequence;
        CageAsset::create(['kode' => $code, 'barcode' => $code, 'pallet_type_id' => $this->pallet->id]);

        return array_replace(['customer_id' => $this->customer->id, 'product_id' => $this->products[0]->id,
            'cage_asset_kode' => $code, 'gross_kg' => 120, 'tare_kg' => 20, 'jumlah_dus' => 10, 'planned_location_id' => $this->floor->id,
            'truck_plate' => 'B 1234 PLAN', 'storage_plans' => $this->plans()], $extra);
    }

    private function preview(Product $product): Cage
    {
        return new Cage(['customer_id' => $this->customer->id, 'product_id' => $product->id, 'net_kg' => 100, 'tare_kg' => 20]);
    }

    public function test_deferred_racks_force_floor_and_reject_new_rack_intake_even_with_a_manual_request(): void
    {
        $rack = $this->rack();
        config(['app.rack_storage_enabled' => false]);
        $service = app(InboundStoragePlanService::class);
        $this->assertFalse($service->configuredRacks()->exists());
        foreach (['auto', 'floor', 'rack'] as $choice) {
            $this->assertSame('floor', $service->decision(['expected_cages' => 1, 'storage_type' => $choice])['effective_type']);
        }
        $this->assertSame('floor', $service->normalize($this->customer->id, [['product_id' => $this->products[0]->id,
            'expected_cages' => 1, 'storage_type' => 'rack']])[0]['storage_type']);
        $suggestions = app(LocationSuggestionService::class);
        $this->assertSame($this->floor->id, $suggestions->suggest($this->preview($this->products[0]), 'rack')->id);
        $this->assertFalse($suggestions->availableLocations()->contains('id', $rack->id));
        $page = Livewire::test(InboundWork::class)->fillForm($this->data());
        $page->assertDontSee('Pilihan penyimpanan')->assertSee('Saat ini penyimpanan menggunakan lantai.')->assertSeeHtml('id="inbound-location-info"');
        $this->assertNotContains($rack->id, array_column($page->instance()->locationData, 'id'));
        $page->call('chooseLocation', $rack->id)->assertHasErrors(['data.planned_location_id']);
        try {
            app(InboundIntakeService::class)->store(null, $this->data(['planned_location_id' => $rack->id]), $this->admin, (string) Str::uuid());
            $this->fail('Deferred rack accepted a new intake');
        } catch (ValidationException $error) {
            $this->assertStringContainsString('Penyimpanan rak ditunda', $error->getMessage());
        }
        $this->assertDatabaseCount('cages', 0);
        $this->assertDatabaseCount('inbound_orders', 0);
        $this->assertDatabaseCount('stock_movements', 0);
        $this->assertSame('normal', $rack->fresh()->status);
    }

    public function test_threshold_is_inclusive_and_decisions_are_per_sku_not_total_truck_stock(): void
    {
        $this->rack();
        $service = app(InboundStoragePlanService::class);
        $decisions = array_map(fn ($plan) => $service->decision($plan)['effective_type'], $this->plans());
        $this->assertSame(['floor', 'rack', 'rack'], $decisions);
        $this->assertSame('floor', $service->decision(['expected_cages' => 3])['effective_type']);
        $this->assertSame('rack', $service->decision(['expected_cages' => 2])['effective_type']);
        $this->assertSame('floor', $service->decision(null)['effective_type']);
        $this->assertDatabaseCount('cages', 0);
    }

    public function test_without_operational_racks_all_recommendations_fall_back_to_floor(): void
    {
        $service = app(InboundStoragePlanService::class);
        $this->assertTrue($service->decision($this->plans()[1])['fallback']);
        $this->assertSame('floor', $service->decision($this->plans()[1])['effective_type']);
        $this->rack(['status' => 'blocked', 'max_weight_kg' => null]);
        $this->assertFalse($service->configuredRacks()->exists());
        $this->assertSame('floor', $service->decision(['expected_cages' => 1, 'storage_type' => 'rack'])['effective_type']);
    }

    public function test_admin_choice_overrides_each_sku_independently(): void
    {
        $this->rack();
        $service = app(InboundStoragePlanService::class);
        $plans = $this->plans();
        $plans[0]['storage_type'] = 'rack';
        $plans[1]['storage_type'] = 'floor';
        $this->assertSame(['rack', 'floor', 'rack'], array_map(fn ($plan) => $service->decision($plan)['effective_type'], $plans));
        $this->assertSame('floor', $service->decision($this->plans()[0])['effective_type']);
    }

    public function test_plan_is_saved_once_per_receipt_and_retry_does_not_create_estimated_cages(): void
    {
        $data = $this->data();
        $token = (string) Str::uuid();
        $service = app(InboundIntakeService::class);
        $first = $service->store(null, $data, $this->admin, $token);
        $this->assertSame($first->id, $service->store(null, $data, $this->admin, $token)->id);
        $this->assertSame($this->plans(), $first->inboundOrder->storage_plans);
        $secondData = $this->data();
        unset($secondData['storage_plans']);
        $second = $service->store($first->inbound_id, $secondData, $this->admin, (string) Str::uuid());
        $this->assertSame($first->inbound_id, $second->inbound_id);
        $this->assertSame($this->plans(), $second->inboundOrder->storage_plans);
        $this->assertDatabaseCount('cages', 2);
        $this->assertDatabaseCount('inbound_orders', 1);
        $this->assertSame(1, ActivityLog::where('aksi', 'inbound.storage_plan')->count());
    }

    public function test_same_sku_in_another_arrival_has_its_own_estimate_and_actual_count_is_not_capped(): void
    {
        $service = app(InboundIntakeService::class);
        $plans = [['product_id' => $this->products[0]->id, 'expected_cages' => 1, 'storage_type' => 'auto']];
        $first = $service->store(null, $this->data(['storage_plans' => $plans]), $this->admin, (string) Str::uuid());
        $service->store($first->inbound_id, $this->data(['storage_plans' => $plans]), $this->admin, (string) Str::uuid());
        $next = $service->store(null, $this->data(), $this->admin, (string) Str::uuid());
        $this->assertNotSame($first->inbound_id, $next->inbound_id);
        $this->assertSame(1, $first->inboundOrder->fresh()->storage_plans[0]['expected_cages']);
        $this->assertSame(7, $next->inboundOrder->storage_plans[0]['expected_cages']);
        $this->assertSame(2, $first->inboundOrder->cages()->count());
    }

    public function test_server_rejects_duplicate_foreign_sku_and_invalid_estimates_without_any_transaction(): void
    {
        $otherCustomer = Customer::create(['kode' => 'OTHER', 'nama' => 'PT Perkiraan Lain']);
        $other = Product::create(['customer_id' => $otherCustomer->id, 'kode' => 'OTHER', 'deskripsi' => 'Lain', 'uom' => 'dus']);
        $invalidPlans = [
            [array_replace($this->plans()[0], ['product_id' => $other->id])],
            [$this->plans()[0], $this->plans()[0]],
            [array_replace($this->plans()[0], ['expected_cages' => 0])],
            [array_replace($this->plans()[0], ['expected_cages' => 1.5])],
            [array_replace($this->plans()[0], ['expected_cages' => 100001])],
            [array_replace($this->plans()[0], ['storage_type' => 'invalid'])],
        ];
        foreach ($invalidPlans as $plans) {
            try {
                app(InboundIntakeService::class)->store(null, $this->data(['storage_plans' => $plans]), $this->admin, (string) Str::uuid());
                $this->fail('Invalid storage plan accepted');
            } catch (ValidationException $e) {
                $this->assertStringContainsString('storage_plans.', array_key_first($e->errors()));
            }
        }
        $this->assertDatabaseCount('inbound_orders', 0);
        $this->assertDatabaseCount('cages', 0);
        $this->assertDatabaseCount('stock_movements', 0);
    }

    public function test_failed_cage_save_rolls_back_plan_changes_and_existing_destinations_stay_unchanged(): void
    {
        $service = app(InboundIntakeService::class);
        $first = $service->store(null, $this->data(), $this->admin, (string) Str::uuid());
        $before = $first->fresh()->getRawOriginal();
        $plans = $this->plans();
        $plans[0]['storage_type'] = 'rack';
        try {
            $service->store($first->inbound_id, $this->data(['storage_plans' => $plans, 'gross_kg' => 1]), $this->admin, (string) Str::uuid());
            $this->fail('Invalid weight accepted');
        } catch (ValidationException) {
            $this->assertSame($this->plans(), $first->inboundOrder->fresh()->storage_plans);
        }
        $service->store($first->inbound_id, $this->data(['storage_plans' => $plans]), $this->admin, (string) Str::uuid());
        $this->assertSame($before, $first->fresh()->getRawOriginal());
        $this->assertSame('rack', $first->inboundOrder->fresh()->storage_plans[0]['storage_type']);
    }

    public function test_suggestions_follow_storage_type_across_rooms_and_check_rack_load_and_capacity(): void
    {
        $rack = $this->rack();
        $service = app(LocationSuggestionService::class);
        $preview = $this->preview($this->products[1]);
        $this->assertSame($rack->id, $service->suggest($preview, 'rack')->id);
        $this->assertSame($this->floor->id, $service->suggest($preview, 'floor')->id);
        $preview->net_kg = 201;
        $this->assertNull($service->suggest($preview, 'rack'));
        $preview->net_kg = 100;
        app(InboundIntakeService::class)->store(null, $this->data(['product_id' => $this->products[1]->id, 'planned_location_id' => $rack->id]), $this->admin, (string) Str::uuid());
        $this->assertNull($service->suggest($preview, 'rack'));
        $this->assertSame('rack', app(InboundStoragePlanService::class)->decision($this->plans()[1])['effective_type']);
    }

    public function test_pending_cage_reuses_its_printed_destination_despite_a_later_plan_override(): void
    {
        $this->rack();
        $cage = app(InboundIntakeService::class)->store(null, $this->data(), $this->admin, (string) Str::uuid());
        $plans = $this->plans();
        $plans[0]['storage_type'] = 'rack';
        $cage->inboundOrder->update(['storage_plans' => $plans]);
        $this->assertSame($this->floor->id, app(LocationSuggestionService::class)->suggest($cage)->id);
        $cage->planned_location_id = null;
        $this->assertSame('rack', app(InboundStoragePlanService::class)->typeForCage($cage));
        $this->assertSame('rack', app(LocationSuggestionService::class)->suggest($cage)->location_type);
    }

    public function test_ui_retains_multi_sku_plans_between_cages_reload_and_new_receipt_reset(): void
    {
        $plans = $this->plans();
        $page = Livewire::test(InboundWork::class)->fillForm($this->data())->call('save')->assertHasNoFormErrors();
        $this->assertSame($plans, array_values($page->get('data.storage_plans')));
        $page->fillForm($this->data(['product_id' => $this->products[1]->id, 'planned_location_id' => Location::create([
            'kode' => '1-01-02', 'chamber' => '1', 'baris' => '01', 'kolom' => 2, 'kapasitas' => 10, 'status' => 'normal',
        ])->id]))->call('save')->assertHasNoFormErrors();
        $this->assertDatabaseCount('inbound_orders', 1);
        $this->assertDatabaseCount('cages', 2);
        $this->assertSame($plans, array_values(Livewire::test(InboundWork::class)->get('data.storage_plans')));
        $page->call('newReceipt')->assertSet('orderId', null);
        $this->assertSame([], $page->get('data.storage_plans'));
    }

    public function test_ui_updates_rack_suggestion_after_weight_and_allows_one_click_floor_override(): void
    {
        $rack = $this->rack();
        $page = Livewire::test(InboundWork::class)->fillForm(['customer_id' => $this->customer->id,
            'product_id' => $this->products[1]->id, 'storage_plans' => $this->plans()])->call('suggestDestination')
            ->assertSet('data.planned_location_id', null)->assertSee('Isi berat kotor untuk mendapatkan saran lokasi rak.');
        $page->set('data.gross_kg', 120)->assertSet('data.planned_location_id', $rack->id)
            ->assertDontSee('Isi berat kotor untuk mendapatkan saran lokasi rak.');
        $keys = array_keys($page->get('data.storage_plans'));
        $page->set('data.storage_plans.'.$keys[1].'.storage_type', 'floor')->assertSet('data.planned_location_id', $this->floor->id);
        $this->assertDatabaseCount('cages', 0);
    }

    public function test_supervisor_configures_threshold_and_admin_cannot_save_it_from_a_stale_page(): void
    {
        $this->rack();
        $this->actingAs($this->supervisor);
        $this->assertSame(3, Setting::floorRackThreshold());
        $page = Livewire::test(Pengaturan::class)->fillForm(['floor_rack_threshold' => 2])->call('save')->assertHasNoFormErrors();
        $this->assertSame(2, Setting::floorRackThreshold());
        $this->assertSame('floor', app(InboundStoragePlanService::class)->decision($this->plans()[1])['effective_type']);
        foreach ([0, 10001, 1.5] as $invalid) {
            $page->fillForm(['floor_rack_threshold' => $invalid])->call('save')->assertHasFormErrors(['floor_rack_threshold']);
        }
        $this->assertSame(2, Setting::floorRackThreshold());
        $page = Livewire::test(Pengaturan::class)->fillForm(['floor_rack_threshold' => 4]);
        $this->actingAs($this->admin);
        $page->call('save')->assertForbidden();
        $this->assertSame(2, Setting::floorRackThreshold());
    }

    public function test_forklift_and_gate_cannot_write_plans_through_intake(): void
    {
        $this->expectException(HttpException::class);
        app(InboundIntakeService::class)->store(null, $this->data(), User::factory()->forkliftDriver()->create(), (string) Str::uuid());
    }
}
