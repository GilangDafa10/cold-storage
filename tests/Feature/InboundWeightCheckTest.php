<?php

namespace Tests\Feature;

use App\Filament\Pages\InboundWork;
use App\Models\ActivityLog;
use App\Models\CageAsset;
use App\Models\Customer;
use App\Models\InboundOrder;
use App\Models\Location;
use App\Models\PalletType;
use App\Models\Product;
use App\Models\Setting;
use App\Models\User;
use App\Services\CreateInboundCage;
use App\Services\InboundWeightCheckService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\TestCase;

class InboundWeightCheckTest extends TestCase
{
    use RefreshDatabase;

    private Customer $customer;

    private Product $product;

    private InboundOrder $order;

    private CageAsset $asset;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->actingAs(User::factory()->admin()->create());
        $this->customer = Customer::create(['kode' => 'WEIGHT', 'nama' => 'PT Uji Berat']);
        $this->product = Product::create(['customer_id' => $this->customer->id, 'kode' => 'W-SKU', 'deskripsi' => 'Produk Timbang', 'uom' => 'dus', 'berat_per_dus' => 10]);
        $this->order = InboundOrder::create(['customer_id' => $this->customer->id, 'tanggal' => today()]);
        $pallet = PalletType::create(['nama' => 'Palet Timbang', 'tare_kg' => 20]);
        $this->asset = CageAsset::create(['kode' => 'W-0001', 'barcode' => 'W-0001', 'pallet_type_id' => $pallet->id]);
    }

    private function data(array $extra = []): array
    {
        return array_merge(['customer_id' => $this->customer->id, 'product_id' => $this->product->id, 'cage_asset_kode' => $this->asset->kode,
            'lot_no' => 'WEIGHT-LOT', 'gross_kg' => 220, 'tare_kg' => 20, 'jumlah_dus' => 20, 'stock_status' => 'Normal'], $extra);
    }

    public function test_normal_weight_is_saved_without_reason_and_actual_weight_is_unchanged(): void
    {
        $cage = app(CreateInboundCage::class)->handle($this->order, $this->data());
        $this->assertEquals(200, $cage->net_kg);
        $this->assertNull($cage->inbound_weight_variance_reason);
        $this->assertSame(0, ActivityLog::where('aksi', 'inbound.selisih_berat')->count());
    }

    public function test_deviation_is_rejected_before_stock_or_cage_is_written(): void
    {
        try {
            app(CreateInboundCage::class)->handle($this->order, $this->data(['jumlah_dus' => 4]));
            $this->fail('An unexplained deviation must be rejected');
        } catch (ValidationException $error) {
            $this->assertArrayHasKey('weight_variance_reason', $error->errors());
            $this->assertStringContainsString('50.00 kg/dus', $error->getMessage());
        }
        $this->assertDatabaseCount('cages', 0);
        $this->assertDatabaseCount('stock_movements', 0);
    }

    public function test_explained_deviation_preserves_measurement_and_audits_reference_tolerance_and_actor(): void
    {
        $cage = app(CreateInboundCage::class)->handle($this->order, $this->data(['jumlah_dus' => 4, 'weight_variance_reason' => 'Isi karton berbeda, hasil timbang sudah diperiksa']));
        $this->assertEquals(200, $cage->net_kg);
        $this->assertSame(4, $cage->jumlah_dus_sisa);
        $this->assertStringContainsString('sudah diperiksa', $cage->inbound_weight_variance_reason);
        $log = ActivityLog::where('aksi', 'inbound.selisih_berat')->sole();
        $this->assertEquals(50, $log->metadata['actual_kg_per_carton']);
        $this->assertEquals(10, $log->metadata['reference_kg_per_carton']);
        $this->assertEquals(10, $log->metadata['tolerance_percent']);
        $this->assertSame(auth()->id(), $log->user_id);
        $this->assertEquals(200, $cage->stockMovements()->sole()->net_kg);
    }

    public function test_tolerance_bounds_and_setting_are_used_without_rounding_the_ratio_early(): void
    {
        $service = app(InboundWeightCheckService::class);
        foreach ([180, 200, 220] as $net) {
            $this->assertFalse($service->assess($this->product, 20, $net)['outside']);
        }
        foreach ([179.99, 220.01] as $net) {
            $this->assertTrue($service->assess($this->product, 20, $net)['outside']);
        }
        Setting::current()->update(['inbound_weight_tolerance_percent' => 20]);
        $this->assertFalse($service->assess($this->product, 20, 170)['outside']);
        Setting::current()->update(['inbound_weight_tolerance_percent' => 0]);
        $this->assertTrue($service->assess($this->product, 20, 200.01)['outside']);
    }

    public function test_weight_only_missing_reference_and_temporary_sku_do_not_block_intake(): void
    {
        $service = app(InboundWeightCheckService::class);
        $this->assertFalse($service->assess($this->product, null, 200)['checkable']);
        $this->product->update(['berat_per_dus' => null]);
        $this->assertStringContainsString('acuan SKU belum tersedia', $service->assess($this->product, 20, 200)['message']);
        $this->assertFalse($service->assess($this->product, 20, 200)['outside']);
        $this->product->update(['is_temporary' => true, 'berat_per_dus' => 10]);
        $this->assertFalse($service->assess($this->product, 20, 1000)['checkable']);
        $this->product->update(['is_temporary' => false, 'uom' => 'kg']);
        $cage = app(CreateInboundCage::class)->handle($this->order, $this->data(['jumlah_dus' => null]));
        $this->assertNull($cage->jumlah_dus_sisa);
    }

    public function test_intake_screen_shows_ratio_and_requires_reason_without_losing_form_values(): void
    {
        $location = Location::create(['kode' => '1-01-01', 'chamber' => '1', 'baris' => '01', 'kolom' => 1, 'kapasitas' => 10, 'status' => 'normal']);
        $page = Livewire::test(InboundWork::class)->fillForm($this->data(['customer_id' => $this->customer->id,
            'planned_location_id' => $location->id, 'jumlah_dus' => 4]));
        $page->assertSee('50.00 kg/dus')
            ->call('save')->assertHasFormErrors(['weight_variance_reason' => 'required'])->assertSet('data.gross_kg', 220);
        $this->assertDatabaseCount('cages', 0);
        $page->fillForm(['weight_variance_reason' => 'Jumlah dus sesuai, berat aktual telah diperiksa'])->call('save')->assertHasNoFormErrors();
        $this->assertDatabaseCount('cages', 1);
        $this->assertNull($page->get('data')['weight_variance_reason'] ?? null);
    }

    public function test_reason_error_clears_after_a_valid_reason_without_saving_stock(): void
    {
        $location = Location::create(['chamber' => '1', 'block' => 'A', 'lane' => 1, 'depth' => 1, 'position_number' => 1, 'kapasitas' => 10]);
        $page = Livewire::test(InboundWork::class)->fillForm($this->data(['planned_location_id' => $location->id, 'jumlah_dus' => 4]));
        $page->call('save')->assertHasFormErrors(['weight_variance_reason' => 'required'])
            ->set('data.weight_variance_reason', '     ')->assertHasFormErrors(['weight_variance_reason'])
            ->set('data.weight_variance_reason', 'abc')->assertHasFormErrors(['weight_variance_reason'])
            ->set('data.weight_variance_reason', str_repeat('x', 1001))->assertHasFormErrors(['weight_variance_reason'])
            ->set('data.weight_variance_reason', 'Hasil timbang sudah diperiksa')->assertHasNoFormErrors(['weight_variance_reason']);
        $this->assertDatabaseCount('cages', 0);
        $page->call('save')->assertHasNoFormErrors();
        $this->assertDatabaseHas('cages', ['inbound_weight_variance_reason' => 'Hasil timbang sudah diperiksa']);
    }

    public function test_correcting_weight_or_cartons_clears_only_the_obsolete_reason_error(): void
    {
        $location = Location::create(['chamber' => '1', 'block' => 'A', 'lane' => 1, 'depth' => 1, 'position_number' => 1, 'kapasitas' => 10]);
        $page = Livewire::test(InboundWork::class)->fillForm($this->data(['planned_location_id' => $location->id, 'jumlah_dus' => 4, 'stock_status' => null]));
        $page->call('save')->assertHasFormErrors(['weight_variance_reason', 'stock_status'])
            ->set('data.gross_kg', 60)->assertHasNoFormErrors(['weight_variance_reason'])->assertHasFormErrors(['stock_status']);
        $this->assertDatabaseCount('cages', 0);
        $page->set('data.gross_kg', 220)->call('save')->assertHasFormErrors(['weight_variance_reason'])
            ->set('data.jumlah_dus', 20)->assertHasNoFormErrors(['weight_variance_reason'])->assertHasFormErrors(['stock_status']);
        $page->set('data.stock_status', 'Normal')->call('save')->assertHasNoFormErrors();
        $this->assertDatabaseHas('cages', ['net_kg' => 200, 'jumlah_dus_awal' => 20, 'inbound_weight_variance_reason' => null]);
    }

    public function test_server_uses_changed_reference_instead_of_a_stale_form_preview(): void
    {
        $this->product->update(['berat_per_dus' => 5]);
        $this->expectException(ValidationException::class);
        app(CreateInboundCage::class)->handle($this->order, $this->data());
    }
}
