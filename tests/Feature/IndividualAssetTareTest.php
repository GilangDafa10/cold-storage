<?php

namespace Tests\Feature;

use App\CageStatus;
use App\Filament\Pages\InboundWork;
use App\Filament\Pages\Penimbangan;
use App\Filament\Resources\CageAssetResource\Pages\CreateCageAsset;
use App\Filament\Resources\CageAssetResource\Pages\ListCageAssets;
use App\Models\ActivityLog;
use App\Models\Cage;
use App\Models\CageAsset;
use App\Models\Customer;
use App\Models\InboundOrder;
use App\Models\Location;
use App\Models\PalletType;
use App\Models\Product;
use App\Models\Setting;
use App\Models\User;
use App\Services\CageLookupService;
use App\Services\InboundIntakeService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class IndividualAssetTareTest extends TestCase
{
    use RefreshDatabase;

    private User $supervisor;

    private User $admin;

    private CageAsset $asset;

    private Customer $customer;

    private Product $product;

    private Location $location;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Setting::current()->update(['auto_fill_tare' => true]);
        $this->actingAs($this->supervisor = User::factory()->supervisor()->create());
        $this->admin = User::factory()->admin()->create();
        $this->customer = Customer::create(['kode' => 'IND', 'nama' => 'Customer Tare']);
        $this->product = Product::create(['customer_id' => $this->customer->id, 'kode' => 'SKU-IND', 'deskripsi' => 'Produk tare', 'uom' => 'dus']);
        $pallet = PalletType::create(['nama' => 'Cage besi', 'asset_code_prefix' => 'C', 'tare_kg' => 20]);
        $this->asset = CageAsset::create(['kode' => 'A-0001', 'barcode' => 'LEGACY-PLATE', 'pallet_type_id' => $pallet->id]);
        $this->location = Location::create(['kode' => '1-01-01', 'chamber' => '1', 'baris' => '01', 'kolom' => 1, 'kapasitas' => 20]);
    }

    private function data(): array
    {
        return ['customer_id' => $this->customer->id, 'product_id' => $this->product->id,
            'planned_location_id' => $this->location->id, 'cage_asset_kode' => $this->asset->barcode,
            'gross_kg' => 120, 'tare_kg' => $this->asset->fresh()->defaultTareKg(), 'jumlah_dus' => 10, 'lot_no' => 'LOT-IND'];
    }

    private function receive(): Cage
    {
        return app(InboundIntakeService::class)->store(null, $this->data(), $this->admin, (string) Str::uuid());
    }

    public function test_individual_tare_has_priority_and_zero_does_not_fall_back_to_type(): void
    {
        $this->asset->update(['individual_tare_kg' => 17.5]);
        $cage = $this->receive();
        $this->assertSame('17.50', $cage->tare_kg);
        $this->assertSame('102.50', $cage->net_kg);
        $cage->update(['status' => CageStatus::OUT]);
        $this->asset->update(['individual_tare_kg' => 0]);
        $next = $this->receive();
        $this->assertSame('0.00', $next->tare_kg);
        $this->assertSame('120.00', $next->net_kg);
        $this->assertSame('17.50', $cage->fresh()->tare_kg);
    }

    public function test_empty_individual_tare_uses_type_and_clearing_tare_is_audited(): void
    {
        $this->asset->update(['individual_tare_kg' => 17.5]);
        $this->asset->update(['individual_tare_kg' => null]);
        $log = ActivityLog::where('aksi', 'cage_asset.tare')->latest('id')->firstOrFail();
        $cage = $this->receive();
        $this->assertSame('20.00', $cage->tare_kg);
        $this->assertSame(17.5, $log->metadata['before_kg']);
        $this->assertNull($log->metadata['after_kg']);
        $this->assertSame($this->supervisor->id, $log->user_id);
    }

    public function test_supervisor_edit_in_table_saves_tare_and_audit(): void
    {
        Livewire::test(ListCageAssets::class)->callTableAction('edit', $this->asset, data: ['individual_tare_kg' => 125.5])
            ->assertHasNoTableActionErrors();
        $this->assertSame('125.50', $this->asset->fresh()->individual_tare_kg);
        $this->assertDatabaseHas('activity_logs', ['aksi' => 'cage_asset.tare', 'record_id' => $this->asset->id, 'user_id' => $this->supervisor->id]);
        Livewire::test(ListCageAssets::class)->assertSee('Tare Individual (kg)')->assertSee('125.50');
    }

    public function test_supervisor_can_record_initial_tare_when_creating_an_asset(): void
    {
        Livewire::test(CreateCageAsset::class)->fillForm(['pallet_type_id' => $this->asset->pallet_type_id, 'individual_tare_kg' => 12.75])
            ->call('create')->assertHasNoFormErrors();
        $new = CageAsset::where('kode', 'C00001')->sole();
        $this->assertSame('12.75', $new->individual_tare_kg);
        $this->assertDatabaseHas('activity_logs', ['aksi' => 'cage_asset.tare', 'record_id' => $new->id, 'user_id' => $this->supervisor->id]);
    }

    public function test_admin_cannot_change_master_tare_even_through_direct_model_write(): void
    {
        $this->asset->update(['individual_tare_kg' => 17.5]);
        $this->actingAs($this->admin);
        Livewire::test(ListCageAssets::class)->callTableAction('edit', $this->asset, data: ['individual_tare_kg' => 40])
            ->assertHasNoTableActionErrors();
        $this->assertSame('17.50', $this->asset->fresh()->individual_tare_kg);
        try {
            $this->asset->update(['individual_tare_kg' => 40]);
            $this->fail('Admin changed individual tare');
        } catch (HttpException $error) {
            $this->assertSame(403, $error->getStatusCode());
        }
        $this->assertSame('17.50', $this->asset->fresh()->individual_tare_kg);
        $this->assertSame(1, ActivityLog::where('aksi', 'cage_asset.tare')->count());
    }

    public function test_active_contents_block_tare_changes_and_preserve_received_weights(): void
    {
        $this->asset->update(['individual_tare_kg' => 17.5]);
        $cage = $this->receive();
        foreach ([CageStatus::PENDING, CageStatus::STORED, CageStatus::PARTIAL, CageStatus::PICKED] as $status) {
            $cage->update(['status' => $status]);
            try {
                $this->asset->fresh()->update(['individual_tare_kg' => 25]);
                $this->fail('Filled asset tare changed');
            } catch (ValidationException $error) {
                $this->assertArrayHasKey('individual_tare_kg', $error->errors());
            }
        }
        $this->assertSame('17.50', $this->asset->fresh()->individual_tare_kg);
        $this->assertSame('102.50', $cage->fresh()->net_kg);
        $this->assertSame(1, ActivityLog::where('aksi', 'cage_asset.tare')->count());
    }

    public function test_stale_tare_edit_is_rejected_without_overwriting_newer_measurement(): void
    {
        $stale = $this->asset->fresh();
        $this->asset->update(['individual_tare_kg' => 17.5]);
        try {
            $stale->update(['individual_tare_kg' => 25]);
            $this->fail('Stale tare overwritten');
        } catch (ValidationException $error) {
            $this->assertStringContainsString('sudah berubah', $error->errors()['individual_tare_kg'][0]);
        }
        $this->assertSame('17.50', $this->asset->fresh()->individual_tare_kg);
    }

    public function test_invalid_tare_does_not_save_or_create_audit(): void
    {
        foreach ([-1, 1.234, 'abc', 100000000] as $value) {
            try {
                $this->asset->fresh()->update(['individual_tare_kg' => $value]);
                $this->fail('Invalid tare saved');
            } catch (ValidationException $error) {
                $this->assertArrayHasKey('individual_tare_kg', $error->errors());
            }
        }
        $this->assertNull($this->asset->fresh()->individual_tare_kg);
        $this->assertSame(0, ActivityLog::where('aksi', 'cage_asset.tare')->count());
    }

    public function test_inbound_form_and_preview_use_individual_tare_and_save_the_same_weight(): void
    {
        $this->asset->update(['individual_tare_kg' => 17.5]);
        $this->actingAs($this->admin);
        $page = Livewire::test(InboundWork::class)->fillForm($this->data())->assertFormSet(['tare_kg' => 17.5]);
        $this->assertSame(17.5, $page->instance()->labelPreview['tare']);
        $page->call('save')->assertHasNoFormErrors();
        $this->assertSame('102.50', Cage::sole()->net_kg);
        $this->assertSame('17.50', $this->asset->fresh()->individual_tare_kg);
    }

    public function test_legacy_weighing_form_uses_individual_tare_without_override_reason(): void
    {
        $this->asset->update(['individual_tare_kg' => 17.5]);
        $this->actingAs($this->admin);
        $order = InboundOrder::create(['customer_id' => $this->customer->id, 'tanggal' => today()]);
        Livewire::test(Penimbangan::class)->fillForm(['inbound_id' => $order->id])->fillForm($this->data() + ['stock_status' => 'Normal'])
            ->assertFormSet(['tare_kg' => 17.5])->call('create')->assertHasNoFormErrors();
        $this->assertSame('102.50', Cage::sole()->net_kg);
    }

    public function test_receiving_rechecks_default_tare_from_locked_asset_not_stale_lookup(): void
    {
        $stale = $this->asset->fresh();
        $this->asset->update(['individual_tare_kg' => 17.5]);
        $lookup = \Mockery::mock(CageLookupService::class)->makePartial();
        $lookup->shouldReceive('findAsset')->andReturn($stale);
        $this->app->instance(CageLookupService::class, $lookup);
        $this->assertSame('17.50', $this->receive()->tare_kg);
    }
}
