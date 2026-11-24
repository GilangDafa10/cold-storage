<?php

namespace Tests\Feature;

use App\CageStatus;
use App\Filament\Pages\InboundWork;
use App\Filament\Pages\OutboundData;
use App\Filament\Pages\OutboundWork;
use App\Filament\Pages\ScanPutaway;
use App\Models\ActivityLog;
use App\Models\Cage;
use App\Models\CageAsset;
use App\Models\Customer;
use App\Models\Location;
use App\Models\OutboundOrder;
use App\Models\PalletType;
use App\Models\Pick;
use App\Models\Product;
use App\Models\Setting;
use App\Models\StockMovement;
use App\Models\User;
use App\Services\AdminDockService;
use App\Services\FifoService;
use App\Services\FloorLocationService;
use App\Services\InboundIntakeService;
use App\Services\OperationalDataQuery;
use App\Services\OutboundDispatchService;
use App\Services\PdaPickService;
use App\Services\PendingGateOutService;
use App\Services\TemporarySkuService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class AdminRevisionTest extends TestCase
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
        $this->admin = User::factory()->admin()->create();
        $this->actingAs($this->admin);
        $this->customer = Customer::create(['kode' => 'ADMIN-REV', 'nama' => 'PT Uji Admin', 'fifo_mode' => 'strict']);
        $this->product = Product::create(['customer_id' => $this->customer->id, 'kode' => 'SKU-ADM', 'deskripsi' => 'Produk Admin', 'uom' => 'dus']);
        $this->pallet = PalletType::create(['nama' => 'Palet Admin', 'tare_kg' => 20]);
        $this->location = Location::create(['kode' => '1-01-01', 'chamber' => '1', 'baris' => '01', 'kolom' => 1, 'kapasitas' => 10, 'status' => 'normal']);
    }

    private function data(array $extra = []): array
    {
        $code = 'ADM-'.Str::upper(Str::random(6));
        CageAsset::create(['kode' => $code, 'barcode' => $code, 'pallet_type_id' => $this->pallet->id]);

        return array_merge(['customer_id' => $this->customer->id, 'product_id' => $this->product->id,
            'cage_asset_kode' => $code, 'gross_kg' => 420, 'tare_kg' => 20, 'jumlah_dus' => 40, 'stock_status' => 'Normal',
            'truck_plate' => 'B 9123 XY', 'planned_location_id' => $this->location->id], $extra);
    }

    private function intake(array $extra = []): Cage
    {
        return app(InboundIntakeService::class)->store(null, $this->data($extra), $this->admin, (string) Str::uuid());
    }

    private function task(int $quantity = 8): array
    {
        $cage = $this->intake();
        app(FloorLocationService::class)->place($cage->id, $this->location->id, $this->admin);
        $order = app(OutboundDispatchService::class)->save(null, ['customer_id' => $this->customer->id,
            'tujuan' => 'Karawang', 'no_kendaraan' => 'B-1234-ADM',
            'lines' => [['product_id' => $this->product->id, 'qty_diminta' => $quantity, 'uom' => 'dus']]], $this->admin, (string) Str::uuid());

        return [$cage->fresh(), $order, $order->picks()->sole()];
    }

    public function test_blank_lot_expired_hold_and_tare_audit_are_applied_at_intake(): void
    {
        $cage = $this->intake(['tare_kg' => 25, 'expiry_date' => today()->subDay()->toDateString()]);
        $this->assertSame('B9123XY-'.today()->format('Ymd'), $cage->lot_no);
        $this->assertSame('Hold', $cage->stock_status);
        $this->assertSame('395.00', $cage->net_kg);
        $log = ActivityLog::where('aksi', 'inbound.ubah_tare')->sole();
        $this->assertEquals(20, $log->metadata['before_kg']);
        $this->assertEquals(25, $log->metadata['after_kg']);
        $this->assertSame($this->admin->id, $log->user_id);
    }

    public function test_same_receipt_preserves_truck_services_without_creating_extra_orders(): void
    {
        $first = $this->intake(['plugin_jam' => 2, 'overtime_jam' => 1]);
        $next = app(InboundIntakeService::class)->store($first->inbound_id, $this->data(['plugin_jam' => 99]), $this->admin, (string) Str::uuid());
        $this->assertSame($first->inbound_id, $next->inbound_id);
        $this->assertSame('2.00', $first->inboundOrder->plugin_jam);
        $this->assertDatabaseCount('inbound_orders', 1);
    }

    public function test_temporary_sku_is_reused_and_cannot_be_dispatched_until_completed(): void
    {
        $temporary = app(TemporarySkuService::class)->forCustomer($this->customer->id, $this->admin);
        $this->assertSame($temporary->id, app(TemporarySkuService::class)->forCustomer($this->customer->id, $this->admin)->id);
        $cage = $this->intake(['product_id' => $temporary->id]);
        app(FloorLocationService::class)->place($cage->id, $this->location->id, $this->admin);
        $this->assertCount(0, app(FifoService::class)->availableCagesFifoOrder($this->customer->id, $temporary->id));
        Livewire::test(InboundWork::class)->assertSee('SKU belum lengkap');
        app(TemporarySkuService::class)->complete($cage, $this->product->id, $this->admin);
        $this->assertSame($this->product->id, $cage->fresh()->product_id);
        $this->assertSame(1, ActivityLog::where('aksi', 'inbound.lengkapi_sku')->count());
    }

    public function test_admin_partial_weigh_return_and_order_loading_record_stock_once(): void
    {
        [$cage, $order, $pick] = $this->task();
        $service = app(AdminDockService::class);
        $service->weigh($pick, 8, 340, $cage->barcode, null, $this->admin);
        $this->assertSame(32, $cage->fresh()->jumlah_dus_sisa);
        $this->assertSame('320.00', $cage->fresh()->net_kg);
        $this->assertNull($cage->fresh()->location_id);
        $this->assertNotNull($cage->fresh()->return_pending_at);
        $this->assertNull($pick->fresh()->gateout_at);
        $this->assertSame(1, app(PendingGateOutService::class)->query()->count());
        $this->assertCount(0, app(FifoService::class)->availableCagesFifoOrder($this->customer->id, $this->product->id));
        Livewire::test(ScanPutaway::class)->assertSee($cage->cage_id);
        app(FloorLocationService::class)->place($cage->id, $this->location->id, $this->admin);
        $this->assertNull($cage->fresh()->return_pending_at);
        $this->assertSame(CageStatus::PARTIAL, $cage->fresh()->status);
        $service->load($pick, $order->no, $this->admin);
        $this->assertNotNull($pick->fresh()->gateout_at);
        $this->assertSame('selesai', $order->fresh()->status);
        $this->assertSame(1, StockMovement::where('tipe', 'OUT')->count());
        $this->assertSame('80.00', $pick->fresh()->net_kg_keluar);
        $this->assertSame(32, $cage->fresh()->jumlah_dus_sisa);
    }

    public function test_abnormal_weight_requires_reason_and_rolls_back_before_saving(): void
    {
        [$cage, $order, $pick] = $this->task();
        try {
            app(AdminDockService::class)->weigh($pick, 8, 250, $cage->barcode, null, $this->admin);
            $this->fail('Expected weight warning');
        } catch (ValidationException $error) {
            $this->assertArrayHasKey('reason', $error->errors());
        }
        $this->assertNull($pick->fresh()->picked_at);
        $this->assertSame(40, $cage->fresh()->jumlah_dus_sisa);
        app(AdminDockService::class)->weigh($pick, 8, 250, $cage->barcode, 'Dus berbeda ukuran, hasil timbang diverifikasi', $this->admin);
        $this->assertNotNull($pick->fresh()->weight_variance_reason);
    }

    public function test_claimed_task_cannot_be_taken_over_by_admin(): void
    {
        [$cage, $order, $pick] = $this->task();
        $driver = User::factory()->forkliftDriver()->create();
        app(PdaPickService::class)->claim($pick, $driver, (string) Str::uuid());
        $this->expectException(ValidationException::class);
        app(AdminDockService::class)->weigh($pick, 8, 340, $cage->barcode, null, $this->admin);
    }

    public function test_full_loading_and_duplicate_request_never_deduct_stock_twice(): void
    {
        [$cage, $order, $pick] = $this->task(40);
        app(AdminDockService::class)->load($pick, $cage->barcode, $this->admin);
        $this->assertSame(CageStatus::OUT, $cage->fresh()->status);
        try {
            app(AdminDockService::class)->load($pick, $cage->barcode, $this->admin);
            $this->fail('Duplicate accepted');
        } catch (ValidationException) {
            $this->assertSame(1, StockMovement::where('tipe', 'OUT')->count());
        }
    }

    public function test_admin_actions_show_ranges_and_require_order_for_partial_loading(): void
    {
        [$cage, $order, $pick] = $this->task();
        $page = Livewire::withQueryParams(['order' => $order->id])->test(OutboundWork::class);
        $page->mountAction('weighPartial', ['pick' => $pick->id])->assertSee('Rentang: lebih dari 20.00 kg');
        $page->setActionData(['barcode' => $cage->barcode, 'cartons' => 8, 'gross_remaining' => 340])
            ->callMountedAction()->assertHasNoActionErrors()->assertActionMounted('loadWeighed')->unmountAction();
        $this->assertNull($pick->fresh()->gateout_at);
        $page->mountAction('confirmLoading', ['pick' => $pick->id])->assertActionDataSet(['identifier' => $order->no])
            ->setActionData(['identifier' => $cage->barcode])
            ->callMountedAction()->assertHasActionErrors(['identifier']);
        $this->assertNull($pick->fresh()->gateout_at);
        $page->unmountAction()->mountAction('confirmLoading', ['pick' => $pick->id])
            ->assertActionDataSet(['identifier' => $order->no])->callMountedAction()->assertHasNoActionErrors();
        $this->assertNotNull($pick->fresh()->gateout_at);
        $this->assertSame(1, StockMovement::where('tipe', 'OUT')->count());
    }

    public function test_partial_loading_uses_the_order_currently_open_in_the_data_drawer(): void
    {
        $dock = app(AdminDockService::class);
        $page = Livewire::test(OutboundData::class);
        [$firstCage, $firstOrder, $firstPick] = $this->task();
        $dock->weigh($firstPick, 8, 340, $firstCage->barcode, null, $this->admin);
        [$secondCage, $secondOrder, $secondPick] = $this->task();
        $dock->weigh($secondPick, 8, 340, $secondCage->barcode, null, $this->admin);
        $openConfirmation = function (OutboundOrder $order, Pick $pick) use ($page): void {
            $row = OperationalDataQuery::outbound()->where('pick_id', $pick->id)->sole();
            $page->mountAction('editDataOrder', ['row' => $row->id])->assertSet('orderId', $order->id)->call('toggleOutboundTasks')
                ->call('mountAction', 'confirmLoading', ['pick' => $pick->id])
                ->assertActionDataSet(['identifier' => $order->no]);
        };
        $openConfirmation($firstOrder, $firstPick);
        $page->unmountAction()->unmountAction();
        $openConfirmation($secondOrder, $secondPick);
        $page->callMountedAction()->assertHasNoActionErrors();
        $this->assertNull($firstPick->fresh()->gateout_at);
        $this->assertNotNull($secondPick->fresh()->gateout_at);
    }

    public function test_full_cage_loading_keeps_the_scanner_empty_and_requires_the_cage_barcode(): void
    {
        [$cage, $order, $pick] = $this->task(40);
        $page = Livewire::withQueryParams(['order' => $order->id])->test(OutboundWork::class)
            ->mountAction('confirmLoading', ['pick' => $pick->id])->assertActionDataSet(['identifier' => null]);
        $page->callMountedAction()->assertHasActionErrors(['identifier' => 'required']);
        $this->assertNull($pick->fresh()->gateout_at);
        $page->setActionData(['identifier' => $cage->barcode])->callMountedAction()->assertHasNoActionErrors();
        $this->assertNotNull($pick->fresh()->gateout_at);
    }

    public function test_repeat_last_order_creates_an_unsaved_copy_with_available_stock(): void
    {
        [$cage, $order, $pick] = $this->task();
        $page = Livewire::test(OutboundWork::class)->fillForm(['customer_id' => $this->customer->id])->call('repeatLastOrder');
        $page->assertSet('orderId', null)->assertSet('data.no_kendaraan', 'B-1234-ADM')->assertSet('data.tujuan', 'Karawang');
        $this->assertDatabaseCount('outbound_orders', 1);
        $this->assertStringContainsString('32 dus', $page->instance()->stockPreview($this->product->id, $this->customer->id, 'dus'));
    }

    public function test_temporary_sku_shortcut_populates_product_and_empty_destination(): void
    {
        Livewire::test(InboundWork::class)->fillForm(['customer_id' => $this->customer->id])
            ->callFormComponentAction('product_id', 'temporarySku')->assertHasNoFormComponentActionErrors()
            ->assertSet('data.planned_location_id', $this->location->id)
            ->assertSet('data.product_id', fn ($id) => Product::whereKey($id)->where('is_temporary', true)->exists());
    }

    public function test_return_task_reserves_its_slot_until_placed(): void
    {
        [$cage, $order, $pick] = $this->task();
        Setting::current()->update(['max_stack_height' => 1]);
        $this->location->refresh();
        app(AdminDockService::class)->weigh($pick, 8, 340, $cage->barcode, null, $this->admin);
        $this->assertSame(0, $this->location->occupyingCages()->count());
        $this->assertSame(1, $this->location->committedCageCount());
        $this->assertFalse($this->location->canReceive());
        app(FloorLocationService::class)->place($cage->id, $this->location->id, $this->admin);
        $this->assertSame(1, $this->location->occupyingCages()->count());
    }

    public function test_weight_only_partial_and_full_loading_are_supported(): void
    {
        $this->product->update(['uom' => 'kg']);
        foreach ([80, 400] as $quantity) {
            $cage = $this->intake(['jumlah_dus' => null]);
            app(FloorLocationService::class)->place($cage->id, $this->location->id, $this->admin);
            $order = app(OutboundDispatchService::class)->save(null, ['customer_id' => $this->customer->id,
                'lines' => [['product_id' => $this->product->id, 'qty_diminta' => $quantity, 'uom' => 'kg']]], $this->admin, (string) Str::uuid());
            $pick = $order->picks()->sole();
            if ($quantity === 80) {
                app(AdminDockService::class)->weigh($pick, 80, 340, $cage->barcode, null, $this->admin);
                app(AdminDockService::class)->load($pick, $order->no, $this->admin);
                // Keep the remaining cage out of the next allocation.
                $this->assertNotNull($cage->fresh()->return_pending_at);
            } else {
                app(AdminDockService::class)->load($pick, $cage->barcode, $this->admin);
            }
            $this->assertNull($pick->fresh()->dus_aktual);
            $this->assertEquals($quantity, $pick->fresh()->net_kg_keluar);
            $this->assertNotNull($pick->fresh()->gateout_at);
        }
    }

    public function test_gate_and_forklift_cannot_call_admin_weighing_or_loading(): void
    {
        [$cage, $order, $pick] = $this->task();
        foreach ([User::factory()->gateSecurity()->create(), User::factory()->forkliftDriver()->create()] as $user) {
            try {
                app(AdminDockService::class)->weigh($pick, 8, 340, $cage->barcode, null, $user);
                $this->fail('Forbidden role accepted');
            } catch (HttpException $error) {
                $this->assertSame(403, $error->getStatusCode());
            }
        }
        $this->assertNull($pick->fresh()->picked_at);
    }

    public function test_inbound_page_saves_without_lot_or_tare_reason(): void
    {
        Livewire::test(InboundWork::class)->fillForm($this->data(['tare_kg' => 25]))->call('save')->assertHasNoFormErrors();
        $this->assertDatabaseCount('cages', 1);
    }
}
