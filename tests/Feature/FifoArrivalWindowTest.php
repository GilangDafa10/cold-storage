<?php

namespace Tests\Feature;

use App\CageStatus;
use App\FifoMode;
use App\Filament\Pages\OutboundWork;
use App\Filament\Pages\Pengaturan;
use App\Models\ActivityLog;
use App\Models\Cage;
use App\Models\CageAsset;
use App\Models\Customer;
use App\Models\InboundOrder;
use App\Models\Location;
use App\Models\OutboundLine;
use App\Models\OutboundOrder;
use App\Models\PalletType;
use App\Models\Product;
use App\Models\Setting;
use App\Models\User;
use App\Services\FifoGroupingService;
use App\Services\FifoService;
use App\Services\OutboundDispatchService;
use App\Services\OutboundOrderEditService;
use App\Services\PdaPickService;
use App\Services\PickOverrideService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class FifoArrivalWindowTest extends TestCase
{
    use RefreshDatabase;

    private Customer $customer;

    private Product $product;

    private PalletType $pallet;

    private InboundOrder $inbound;

    private int $sequence = 0;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(now()->setDate(2026, 11, 20)->startOfDay());
        $this->actingAs(User::factory()->admin()->create());
        $this->customer = Customer::create(['kode' => 'WINDOW', 'nama' => 'PT Uji Kelompok']);
        $this->product = Product::create(['customer_id' => $this->customer->id, 'kode' => 'WINDOW-SKU', 'deskripsi' => 'Uji', 'uom' => 'dus']);
        $this->pallet = PalletType::create(['nama' => 'Palet Uji', 'tare_kg' => 20]);
        $this->inbound = InboundOrder::create(['customer_id' => $this->customer->id, 'tanggal' => today()]);
    }

    private function cage(string $date, array $extra = []): Cage
    {
        $code = 'WINDOW-'.++$this->sequence;
        $asset = CageAsset::create(['kode' => $code, 'barcode' => $code, 'pallet_type_id' => $this->pallet->id]);
        $location = Location::create(['kode' => $code, 'chamber' => 'TEST', 'level' => '1', 'kapasitas' => 10]);

        return Cage::create(array_replace([
            'cage_asset_id' => $asset->id, 'customer_id' => $this->customer->id, 'product_id' => $this->product->id,
            'inbound_id' => $this->inbound->id, 'pallet_type_id' => $this->pallet->id,
            'gross_kg' => 120, 'tare_kg' => 20, 'net_kg' => 100, 'jumlah_dus_awal' => 10, 'jumlah_dus_sisa' => 10,
            'lot_no' => 'LOT-'.$code, 'tgl_masuk' => $date, 'placed_at' => $date.' 10:00:00',
            'status' => CageStatus::STORED, 'stock_status' => 'Normal', 'location_id' => $location->id, 'stack_position' => 1,
        ], $extra));
    }

    private function order(float $qty = 5, string $unit = 'dus', bool $zoned = false): OutboundOrder
    {
        $order = OutboundOrder::create(['customer_id' => $this->customer->id, 'tanggal' => today(), 'zoned_workflow' => $zoned]);
        OutboundLine::create(['outbound_id' => $order->id, 'product_id' => $this->product->id, 'qty_diminta' => $qty, 'uom' => $unit]);

        return $order;
    }

    public function test_default_groups_cross_calendar_weeks_and_use_inclusive_anchored_windows_without_chaining(): void
    {
        $this->assertSame(FifoMode::ARRIVAL_WINDOW, $this->customer->fresh()->fifo_mode);
        $grouping = app(FifoGroupingService::class);
        $first = $this->cage('2026-11-01'); // Sunday
        $seventh = $this->cage('2026-11-07');
        $eighth = $this->cage('2026-11-08');
        $thirteenth = $this->cage('2026-11-13');
        $groups = $grouping->metadataFor(collect([$first, $seventh, $eighth, $thirteenth]));
        $this->assertSame('arrival:2026-11-01:7', $groups[$first->id]['key']);
        $this->assertSame($groups[$first->id], $groups[$seventh->id]);
        $this->assertSame('arrival:2026-11-08:7', $groups[$eighth->id]['key']);
        $this->assertSame($groups[$eighth->id], $groups[$thirteenth->id]);
        $this->assertSame('Kedatangan 1 November 2026 – 7 November 2026', $groups[$first->id]['label']);
    }

    public function test_windows_cross_year_boundaries_and_do_not_merge_different_customer_or_sku(): void
    {
        $old = $this->cage('2025-12-29');
        $next = $this->cage('2026-01-04');
        $other = Product::create(['customer_id' => $this->customer->id, 'kode' => 'OTHER', 'deskripsi' => 'Lain', 'uom' => 'dus']);
        $otherSku = $this->cage('2026-01-04', ['product_id' => $other->id]);
        $customer = Customer::create(['kode' => 'OTHER', 'nama' => 'PT Kelompok Lain']);
        $otherCustomer = $this->cage('2026-01-04', ['customer_id' => $customer->id]);
        $groups = app(FifoGroupingService::class)->metadataFor(collect([$old, $next, $otherSku, $otherCustomer]));
        $this->assertSame($groups[$old->id], $groups[$next->id]);
        $this->assertSame('arrival:2026-01-04:7', $groups[$otherSku->id]['key']);
        $this->assertSame('arrival:2026-01-04:7', $groups[$otherCustomer->id]['key']);
    }

    public function test_group_anchor_survives_pick_hold_expiry_and_out_status(): void
    {
        $anchor = $this->cage('2026-11-01');
        $remaining = $this->cage('2026-11-07');
        $next = $this->cage('2026-11-08');
        $grouping = app(FifoGroupingService::class);
        $before = $grouping->metadata($remaining);
        foreach (['Hold', 'Damaged'] as $status) {
            $anchor->update(['stock_status' => $status]);
            $this->assertSame($before, $grouping->metadata($remaining));
        }
        $anchor->update(['status' => CageStatus::OUT, 'jumlah_dus_sisa' => 0, 'net_kg' => 0, 'location_id' => null]);
        $this->assertSame($before, $grouping->metadata($remaining));
        $this->assertNotSame($before['key'], $grouping->metadata($next)['key']);
    }

    public function test_supervisor_changes_tolerance_immediately_but_saved_pick_snapshot_is_unchanged(): void
    {
        $old = $this->cage('2026-11-01');
        $next = $this->cage('2026-11-07');
        $order = $this->order();
        app(FifoService::class)->generatePickList($order);
        $pick = $order->picks()->sole();
        $snapshot = $pick->only(['fifo_mode_snapshot', 'fifo_group_key', 'fifo_group_label']);
        $this->actingAs(User::factory()->supervisor()->create());
        $page = Livewire::test(Pengaturan::class)->fillForm(['fifo_tolerance_days' => 3])->call('save')->assertHasNoFormErrors();
        $this->assertSame(3, Setting::fifoToleranceDays());
        $this->assertNotSame(app(FifoGroupingService::class)->metadata($old)['key'], app(FifoGroupingService::class)->metadata($next)['key']);
        $this->assertSame($snapshot, $pick->fresh()->only(array_keys($snapshot)));
        foreach ([0, 366, 1.5] as $invalid) {
            $page->fillForm(['fifo_tolerance_days' => $invalid])->call('save')->assertHasFormErrors(['fifo_tolerance_days']);
            $this->assertSame(3, Setting::fifoToleranceDays());
        }
        $page = Livewire::test(Pengaturan::class)->fillForm(['fifo_tolerance_days' => 9]);
        $this->actingAs(User::factory()->admin()->create());
        $page->call('save')->assertForbidden();
        $this->assertSame(3, Setting::fifoToleranceDays());
    }

    public function test_top_cage_in_same_group_is_used_without_unstack_even_when_arriving_later(): void
    {
        $this->cage('2026-11-09'); // Closer location, but a newer arrival window; all expiry dates are empty.
        $bottom = $this->cage('2026-11-01');
        $top = $this->cage('2026-11-07', ['location_id' => $bottom->location_id, 'stack_position' => 2]);
        $order = $this->order(zoned: true);
        app(FifoService::class)->generatePickList($order);
        $pick = $order->picks()->sole();
        $this->assertSame($top->id, $pick->cage_id);
        $this->assertSame('arrival:2026-11-01:7', $pick->fifo_group_key);
        $this->assertStringContainsString('paling atas', $pick->fifo_selection_reason);
        $this->assertStringNotContainsString('bongkar', $pick->fifo_selection_reason);
    }

    public static function expiryOrderQuantities(): array
    {
        return [
            'dus' => ['dus', 15, 10, 5],
            'kg' => ['kg', 125, 100, 25],
            'ton' => ['ton', 0.12, 100, 20],
        ];
    }

    #[DataProvider('expiryOrderQuantities')]
    public function test_process_order_exhausts_the_two_nearest_expiry_dates_across_arrival_groups(
        string $unit, float $requested, int $firstAmount, int $secondAmount,
    ): void {
        $stock = $unit === 'dus' ? [] : ['jumlah_dus_awal' => null, 'jumlah_dus_sisa' => null];
        $this->cage('2026-11-01', $stock + ['expiry_date' => '2026-11-29']);
        $middle = $this->cage('2026-11-09', $stock + ['expiry_date' => '2026-11-24']);
        $nearest = $this->cage('2026-11-04', $stock + ['expiry_date' => '2026-11-21']);
        $this->cage('2026-11-01', $stock + ['expiry_date' => null]);
        $this->cage('2026-11-01', $stock + ['expiry_date' => '2026-11-19']);

        $this->withoutVite();
        $page = Livewire::test(OutboundWork::class)->fillForm([
            'customer_id' => $this->customer->id,
            'lines' => [['product_id' => $this->product->id, 'qty_diminta' => $requested, 'uom' => $unit]],
        ])->call('save')->assertHasNoFormErrors();
        $order = OutboundOrder::findOrFail($page->get('orderId'));
        $picks = $order->picks()->orderBy('id')->get();
        $this->assertSame([$nearest->id, $middle->id], $picks->pluck('cage_id')->all());
        $amount = $unit === 'dus' ? 'dus_rencana' : 'net_kg_rencana';
        $this->assertEquals([$firstAmount, $secondAmount], $picks->pluck($amount)->all());
        $this->assertSame(['arrival:2026-11-01:7', 'arrival:2026-11-09:7'], $picks->pluck('fifo_group_key')->all());
        $this->assertStringContainsString('kedaluwarsa', mb_strtolower($picks->first()->fifo_selection_reason));
        $this->assertDatabaseCount('stock_movements', 0);
    }

    public function test_equal_expiries_use_fifo_groups_and_the_accessible_top_cage(): void
    {
        $expiry = ['expiry_date' => '2026-11-25'];
        $this->cage('2026-11-09', $expiry);
        $bottom = $this->cage('2026-11-01', $expiry);
        $top = $this->cage('2026-11-07', $expiry + ['location_id' => $bottom->location_id, 'stack_position' => 2]);
        $order = $this->order(zoned: true);
        app(FifoService::class)->generatePickList($order);
        $pick = $order->picks()->sole();

        $this->assertSame($top->id, $pick->cage_id);
        $this->assertSame('arrival:2026-11-01:7', $pick->fifo_group_key);
        $this->assertFalse($pick->fifo_buried_required);
    }

    public function test_an_earlier_expiry_precedes_the_buried_guard_then_the_guard_survives_regeneration_for_equal_expiries(): void
    {
        $expiry = ['expiry_date' => '2026-12-01'];
        $bottom = $this->cage('2026-10-01', $expiry);
        $top = $this->cage('2026-10-03', $expiry + ['location_id' => $bottom->location_id, 'stack_position' => 2]);
        $earliest = $this->cage('2026-11-19', ['expiry_date' => '2026-11-21']);
        $fifo = app(FifoService::class);
        $firstOrder = $this->order(10, zoned: true);
        $fifo->generatePickList($firstOrder);
        $this->assertSame($earliest->id, $firstOrder->picks()->sole()->cage_id);
        $nextOrder = $this->order(zoned: true);
        $fifo->generatePickList($nextOrder);
        $pick = $nextOrder->picks()->sole();
        $this->assertSame($bottom->id, $pick->cage_id);
        $this->assertTrue($pick->fifo_buried_required);

        $destination = Location::create(['kode' => 'A-FREE', 'chamber' => 'TEST', 'level' => '1']);
        $top->update(['location_id' => $destination->id, 'stack_position' => 1, 'placed_at' => now()]);
        $justReceived = $this->cage('2026-11-20', ['expiry_date' => '2026-11-20']);
        $fifo->generatePickList($nextOrder);
        $this->assertSame($bottom->id, $nextOrder->picks()->sole()->cage_id);
        $this->assertTrue($nextOrder->picks()->sole()->fifo_buried_required);
        $freshOrder = $this->order(zoned: true);
        $fifo->generatePickList($freshOrder);
        $this->assertSame($justReceived->id, $freshOrder->picks()->sole()->cage_id);
    }

    public function test_buried_guard_uses_days_under_the_current_blocker_and_keeps_the_pick_after_unstacking(): void
    {
        $bottom = $this->cage('2026-10-01');
        $top = $this->cage('2026-10-02', [
            'location_id' => $bottom->location_id, 'stack_position' => 2, 'placed_at' => '2026-10-21 16:00:00',
        ]);
        $fifo = app(FifoService::class);
        $order = $this->order(zoned: true);
        $fifo->generatePickList($order);
        $this->assertSame($top->id, $order->picks()->sole()->cage_id, 'At exactly 30 calendar days, the top is still preferred.');
        $this->travel(1)->day();
        $fifo->generatePickList($order);
        $pick = $order->picks()->sole();
        $this->assertSame($bottom->id, $pick->cage_id);
        $this->assertTrue($pick->fifo_buried_required);
        $this->assertStringContainsString('31 hari', $pick->fifo_selection_reason);
        $this->assertSame($bottom->id, $fifo->pickPlan($this->customer->id, $this->product->id)['cages']->first()->id);

        $this->actingAs(User::factory()->supervisor()->create());
        $top->update(['location_id' => Location::whereKeyNot($bottom->location_id)->value('id'), 'stack_position' => 1, 'placed_at' => now()]);
        // A newly accessible stock in the same group would normally win by location order.
        $top->location->update(['kode' => 'A-001']);
        $fifo->generatePickList($order);
        $this->assertSame($bottom->id, $order->picks()->sole()->cage_id);
        $order->update(['dock_finalization' => true]);
        app(OutboundOrderEditService::class)->save($order, ['lines' => [[
            'id' => $order->lines()->sole()->id, 'product_id' => $this->product->id, 'qty_diminta' => 3, 'uom' => 'dus',
        ]]]);
        $pick = $order->picks()->sole();
        $this->assertSame($bottom->id, $pick->cage_id);
        $this->assertSame(3, $pick->dus_rencana);
        $this->assertTrue($pick->fifo_buried_required);
        $override = app(PickOverrideService::class);
        $this->assertFalse($override->candidates($pick)->exists());
        try {
            $override->replace($pick, $top->id, 'Lebih dekat untuk diambil');
            $this->fail('An eligible mandatory pick cannot be replaced after unstacking.');
        } catch (ValidationException $error) {
            $this->assertArrayHasKey('cage_id', $error->errors());
        }
        $this->assertSame($bottom->id, $pick->fresh()->cage_id);
        $bottom->update(['stock_status' => 'Hold']);
        $override->replace($pick, $top->id, 'Cage semula ditahan karena rusak');
        $this->assertFalse($pick->fresh()->fifo_buried_required);
    }

    public function test_weight_order_uses_only_unreserved_overdue_stock_before_unprotected_stock(): void
    {
        $weight = ['jumlah_dus_awal' => null, 'jumlah_dus_sisa' => null];
        $bottom = $this->cage('2026-10-01', $weight);
        $top = $this->cage('2026-10-03', $weight + ['location_id' => $bottom->location_id, 'stack_position' => 2]);
        $fifo = app(FifoService::class);
        $first = $this->order(.08, 'ton', true);
        $fifo->generatePickList($first);
        $this->assertSame($bottom->id, $first->picks()->sole()->cage_id);
        $second = $this->order(30, 'kg', true);
        $fifo->generatePickList($second);
        $picks = $second->picks()->orderBy('id')->get();
        $this->assertSame([$bottom->id, $top->id], $picks->pluck('cage_id')->all());
        $this->assertEquals([20, 10], $picks->pluck('net_kg_rencana')->all());
        $this->assertSame([true, false], $picks->pluck('fifo_buried_required')->all());
    }

    public function test_raised_limit_is_applied_to_continuous_cover_and_oldest_arrival_wins(): void
    {
        $younger = $this->cage('2026-10-02');
        $this->cage('2026-10-04', ['location_id' => $younger->location_id, 'stack_position' => 2, 'placed_at' => '2026-10-20 07:00:00']);
        $oldest = $this->cage('2026-10-01');
        $this->cage('2026-10-03', ['location_id' => $oldest->location_id, 'stack_position' => 2, 'placed_at' => '2026-10-20 07:00:00']);
        $this->cage('2026-10-05', ['location_id' => $oldest->location_id, 'stack_position' => 3, 'placed_at' => today()]);
        $fifo = app(FifoService::class);
        Setting::current()->update(['max_buried_days' => 31]);
        $this->assertNotContains($fifo->pickPlan($this->customer->id, $this->product->id)['cages']->first()->id, [$oldest->id, $younger->id]);
        Setting::current()->update(['max_buried_days' => 30]);
        $plan = $fifo->pickPlan($this->customer->id, $this->product->id);
        $this->assertSame([$oldest->id, $younger->id], $plan['cages']->take(2)->pluck('id')->all());
        $this->assertStringContainsString('31 hari', $plan['reasons'][$oldest->id]);
    }

    public function test_overdue_vertical_stock_does_not_bypass_an_occupied_lane_entrance(): void
    {
        $floor = ['chamber' => '5', 'block' => 'A', 'lane' => 1];
        $front = Location::create($floor + ['depth' => 1]);
        $rear = Location::create($floor + ['depth' => 2]);
        $this->cage('2026-10-06', ['location_id' => $front->id, 'stock_status' => 'Hold']);
        $buried = $this->cage('2026-10-01', ['location_id' => $rear->id]);
        $this->cage('2026-10-03', ['location_id' => $rear->id, 'stack_position' => 2]);
        $this->cage('2026-10-02');
        $order = $this->order(zoned: true);
        $result = app(FifoService::class)->generatePickList($order);
        $this->assertSame(0, $order->picks()->count());
        $this->assertSame(5, $result['lines'][0]['shortage_dus']);
        $this->assertGreaterThan(0, $result['lines'][0]['diagnostics']['blocked_dus']);
        $this->assertSame($rear->id, $buried->fresh()->location_id);
    }

    public function test_accessible_cage_in_oldest_group_is_chosen_before_unstack_or_a_newer_group(): void
    {
        $blocked = $this->cage('2026-11-01');
        $blocker = $this->cage('2026-11-09', ['location_id' => $blocked->location_id, 'stack_position' => 2]);
        $accessible = $this->cage('2026-11-07');
        $order = $this->order(zoned: true);
        app(FifoService::class)->generatePickList($order);
        $this->assertSame($accessible->id, $order->picks()->sole()->cage_id);
        $this->assertDatabaseMissing('picks', ['cage_id' => $blocked->id]);
        $this->assertDatabaseMissing('picks', ['cage_id' => $blocker->id]);
    }

    public function test_unstack_is_allocated_only_after_free_oldest_group_stock_is_exhausted(): void
    {
        $blocked = $this->cage('2026-11-01');
        $blocker = $this->cage('2026-11-09', ['location_id' => $blocked->location_id, 'stack_position' => 2]);
        $accessible = $this->cage('2026-11-07');
        $order = $this->order(15, zoned: true);
        $result = app(FifoService::class)->generatePickList($order);
        $picks = $order->picks()->orderBy('id')->get();
        $this->assertSame([$accessible->id, $blocked->id], $picks->pluck('cage_id')->all());
        $this->assertStringContainsString('pilihan terakhir', $picks->last()->fifo_selection_reason);
        $this->assertSame(0, $result['lines'][0]['shortage_dus']);
        $this->assertDatabaseMissing('picks', ['cage_id' => $blocker->id]);
    }

    public function test_non_zoned_pick_stops_at_blocked_group_instead_of_selecting_newer_stock(): void
    {
        $old = $this->cage('2026-11-01');
        $this->cage('2026-11-09', ['location_id' => $old->location_id, 'stack_position' => 2]);
        $this->cage('2026-11-10');
        $order = $this->order();
        $result = app(FifoService::class)->generatePickList($order);
        $this->assertSame(5, $result['lines'][0]['shortage_dus']);
        $this->assertNotNull($result['lines'][0]['fifo_warning']);
        $this->assertDatabaseCount('picks', 0);
    }

    public function test_unstack_fallback_never_selects_missing_or_blocked_locations(): void
    {
        foreach ([null, 'blocked'] as $status) {
            $old = $this->cage('2026-11-01');
            $this->cage('2026-11-09', ['location_id' => $old->location_id, 'stack_position' => 2]);
            if ($status === null) {
                $old->update(['location_id' => null]);
            } else {
                $old->location->update(['status' => $status]);
            }
        }
        $order = $this->order(zoned: true);
        $result = app(FifoService::class)->generatePickList($order);
        $this->assertSame(5, $result['lines'][0]['shortage_dus']);
        $this->assertDatabaseCount('picks', 0);
    }

    public function test_accessible_depth_one_is_preferred_and_occupied_front_is_never_bypassed(): void
    {
        $front = Location::create(['chamber' => '5', 'block' => 'A', 'lane' => 1, 'depth' => 1, 'location_type' => 'floor', 'kapasitas' => 3]);
        $back = Location::create(['chamber' => '5', 'block' => 'A', 'lane' => 1, 'depth' => 2, 'location_type' => 'floor', 'kapasitas' => 3]);
        $otherFront = Location::create(['chamber' => '5', 'block' => 'B', 'lane' => 1, 'depth' => 1, 'location_type' => 'floor', 'kapasitas' => 3]);
        $rearCage = $this->cage('2026-11-01', ['location_id' => $back->id]);
        $frontCage = $this->cage('2026-11-07', ['location_id' => $otherFront->id]);
        $order = $this->order(zoned: true);
        app(FifoService::class)->generatePickList($order);
        $this->assertSame($frontCage->id, $order->picks()->sole()->cage_id);
        $this->cage('2026-11-10', ['location_id' => $front->id]);
        $order = $this->order(20, zoned: true);
        $result = app(FifoService::class)->generatePickList($order);
        $this->assertDatabaseMissing('picks', ['outbound_id' => $order->id, 'cage_id' => $rearCage->id]);
        $this->assertGreaterThan(0, $result['lines'][0]['shortage_dus']);
    }

    public function test_window_order_applies_to_kg_and_ton_and_preserves_reservations(): void
    {
        $bottom = $this->cage('2026-11-01', ['jumlah_dus_awal' => null, 'jumlah_dus_sisa' => null]);
        $top = $this->cage('2026-11-07', ['jumlah_dus_awal' => null, 'jumlah_dus_sisa' => null, 'location_id' => $bottom->location_id, 'stack_position' => 2]);
        foreach (['kg' => 20, 'ton' => 0.02] as $unit => $qty) {
            $order = $this->order($qty, $unit, true);
            $result = app(FifoService::class)->generatePickList($order);
            $pick = $order->picks()->sole();
            $this->assertSame($top->id, $pick->cage_id);
            $this->assertEquals(20, $pick->net_kg_rencana);
            $this->assertSame(0.0, $result['lines'][0]['shortage_kg']);
            $this->assertSame('arrival:2026-11-01:7', $pick->fifo_group_key);
        }
        $this->assertEquals(40, Cage::whereKey($top->id)->withAllocatedKg()->firstOrFail()->allocated_kg);
    }

    public function test_zoned_order_reserves_both_cells_but_rear_claim_waits_until_front_physically_leaves(): void
    {
        $front = Location::create(['chamber' => '5', 'block' => 'A', 'lane' => 1, 'depth' => 1]);
        $rear = Location::create(['chamber' => '5', 'block' => 'A', 'lane' => 1, 'depth' => 2]);
        $backCage = $this->cage('2026-11-01', ['location_id' => $rear->id]);
        $frontCage = $this->cage('2026-11-07', ['location_id' => $front->id]);
        $room = User::factory()->forkliftDriver()->create(['forklift_zone' => 'room']);
        $this->assertSame('Stok siap dialokasikan: 20 dus.', (new OutboundWork)->stockPreview($this->product->id, $this->customer->id, 'dus'));
        $order = app(OutboundDispatchService::class)->save(null, [
            'customer_id' => $this->customer->id, 'lines' => [['product_id' => $this->product->id, 'uom' => 'dus', 'qty_diminta' => 13]],
        ], auth()->user(), (string) Str::uuid());
        $picks = $order->picks()->orderBy('id')->get();
        $this->assertSame([$frontCage->id, $backCage->id], $picks->pluck('cage_id')->all());
        $this->assertSame([10, 3], $picks->pluck('dus_rencana')->all());
        $this->assertStringContainsString('setelah petak depan', $picks[1]->fifo_selection_reason);
        $pda = app(PdaPickService::class);
        $device = (string) Str::uuid();
        try {
            $pda->claim($picks[1], $room, $device);
            $this->fail('Rear claim must wait for the physical front pick.');
        } catch (ValidationException $e) {
            $this->assertStringContainsString('petak depan '.$front->kode, $e->getMessage());
        }
        $this->assertNull($picks[1]->fresh()->pda_device_id);
        $this->assertNull($picks[1]->fresh()->room_prepared_at);
        $this->assertSame($rear->id, $backCage->fresh()->location_id);
        $this->assertDatabaseCount('forklift_events', 0);
        $this->assertDatabaseMissing('stock_movements', ['cage_id' => $backCage->id, 'tipe' => 'OUT']);
        $task = $pda->claim($picks[0], $room, $device);
        $event = ['event_id' => (string) Str::uuid(), 'device_id' => $device, 'claim_token' => $task['claim_token'],
            'operation' => 'room_prepare', 'barcode' => $task['scan_code'], 'quantity' => 10, 'unit' => 'dus', 'occurred_at' => now()->toISOString()];
        $receipt = $pda->synchronize($picks[0], $room, $event);
        $this->assertEquals($receipt, $pda->synchronize($picks[0]->fresh(), $room, $event));
        $this->assertDatabaseCount('forklift_events', 1);
        $this->assertNull($frontCage->fresh()->location_id);
        $this->assertNotNull($frontCage->fresh()->in_transit_at);
        $this->assertNull($pda->claim($picks[1], $room, $device)['block_reason']);
    }

    public function test_only_front_stock_fully_reserved_by_the_same_order_unlocks_sequential_lane_planning(): void
    {
        $front = Location::create(['chamber' => '5', 'block' => 'A', 'lane' => 1, 'depth' => 1]);
        $rear = Location::create(['chamber' => '5', 'block' => 'A', 'lane' => 1, 'depth' => 2]);
        $frontCage = $this->cage('2026-11-01', ['location_id' => $front->id, 'jumlah_dus_awal' => null, 'jumlah_dus_sisa' => null]);
        $backCage = $this->cage('2026-11-01', ['location_id' => $rear->id, 'jumlah_dus_awal' => null, 'jumlah_dus_sisa' => null]);
        $fifo = app(FifoService::class);
        $other = $this->order(10, 'kg', true);
        $fifo->generatePickList($other);
        $order = $this->order(100, 'kg', true);
        $summary = $fifo->generatePickList($order);
        $this->assertSame(10.0, $summary['lines'][0]['shortage_kg']);
        $this->assertSame($frontCage->id, $order->picks()->sole()->cage_id);
        $other->picks()->delete();
        $order->lines()->create(['product_id' => $this->product->id, 'qty_diminta' => .025, 'uom' => 'ton']);
        $summary = $fifo->generatePickList($order);
        $this->assertSame([0.0, 0.0], array_column($summary['lines'], 'shortage_kg'));
        $this->assertSame([$frontCage->id, $backCage->id], $order->picks()->orderBy('id')->pluck('cage_id')->all());
    }

    public function test_split_kg_and_carton_lines_only_clear_the_cartons_reserved_by_this_order(): void
    {
        $front = Location::create(['chamber' => '5', 'block' => 'A', 'lane' => 1, 'depth' => 1]);
        $rear = Location::create(['chamber' => '5', 'block' => 'A', 'lane' => 1, 'depth' => 2]);
        $frontCage = $this->cage('2026-11-01', ['location_id' => $front->id]);
        $backCage = $this->cage('2026-11-01', ['location_id' => $rear->id]);
        $fifo = app(FifoService::class);
        $other = $this->order(1, zoned: true);
        $fifo->generatePickList($other);
        $order = $this->order(25, 'kg', true);
        $order->update(['dock_finalization' => true]);
        $order->lines()->create(['product_id' => $this->product->id, 'qty_diminta' => 8, 'uom' => 'dus']);
        $summary = $fifo->generatePickList($order);
        $picks = $order->picks()->orderBy('id')->get();
        $this->assertSame([$frontCage->id, $frontCage->id], $picks->pluck('cage_id')->all());
        $this->assertSame([3, 6], $picks->pluck('dus_rencana')->all());
        $this->assertEquals(30, $picks->first()->net_kg_rencana);
        $this->assertSame(2, $summary['lines'][1]['shortage_dus']);

        $other->picks()->delete();
        $summary = $fifo->generatePickList($order);
        $picks = $order->picks()->orderBy('id')->get();
        $this->assertSame([$frontCage->id, $frontCage->id, $backCage->id], $picks->pluck('cage_id')->all());
        $this->assertSame([3, 7, 1], $picks->pluck('dus_rencana')->all());
        $this->assertSame(0, $summary['lines'][1]['shortage_dus']);
    }

    public function test_admin_can_replace_with_later_arrival_in_same_group_but_not_newer_group(): void
    {
        $old = $this->cage('2026-11-01');
        $same = $this->cage('2026-11-07');
        $newer = $this->cage('2026-11-08');
        $order = $this->order();
        app(FifoService::class)->generatePickList($order);
        $pick = $order->picks()->sole();
        $service = app(PickOverrideService::class);
        $this->assertTrue($service->candidates($pick)->whereKey($same->id)->exists());
        $this->assertFalse($service->candidates($pick)->whereKey($newer->id)->exists());
        try {
            $service->replace($pick, $newer->id, 'Cage lebih mudah diakses');
            $this->fail('Newer group must require Supervisor');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('cage_id', $e->errors());
        }
        $this->assertSame($old->id, $pick->fresh()->cage_id);
        $service->replace($pick, $same->id, 'Cage dalam kelompok yang sama');
        $this->assertFalse(ActivityLog::where('aksi', 'outbound.override_cage')->sole()->metadata['fifo_exception']);
        $this->actingAs(User::factory()->supervisor()->create());
        try {
            $service->replace($pick, $newer->id, ' ');
            $this->fail('Reason required');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('alasan_override', $e->errors());
        }
        $service->replace($pick, $newer->id, 'Kelompok lama perlu pemeriksaan fisik');
        $this->assertSame($newer->id, $pick->fresh()->cage_id);
        $log = ActivityLog::where('aksi', 'outbound.override_cage')->orderByDesc('id')->first();
        $this->assertTrue($log->metadata['fifo_exception']);
        $this->assertSame('arrival:2026-11-01:7', $log->metadata['previous_fifo_group']);
        $this->assertSame('arrival:2026-11-08:7', $log->metadata['replacement_fifo_group']);
    }

    public function test_migration_replaces_weekly_default_and_preserves_custom_modes_and_historical_picks(): void
    {
        // A separate connection permits SQLite's table rebuild without the outer
        // RefreshDatabase transaction preventing foreign-key suspension.
        $original = DB::getDefaultConnection();
        config(['database.connections.fifo_migration' => array_replace(config('database.connections.sqlite'), ['database' => ':memory:'])]);
        DB::setDefaultConnection('fifo_migration');
        try {
            Schema::create('settings', fn ($table) => $table->id());
            Schema::create('customers', function ($table) {
                $table->id();
                $table->string('fifo_mode')->default('calendar_week');
            });
            Schema::create('products', function ($table) {
                $table->id();
                $table->foreignId('customer_id')->constrained()->cascadeOnDelete();
                $table->string('fifo_mode')->nullable();
            });
            Schema::create('picks', function ($table) {
                $table->id();
                $table->foreignId('product_id')->constrained()->cascadeOnDelete();
                $table->string('fifo_mode_snapshot');
                $table->string('fifo_group_key');
            });
            DB::table('customers')->insert([
                ['id' => 1, 'fifo_mode' => 'calendar_week'], ['id' => 2, 'fifo_mode' => 'fefo'], ['id' => 3, 'fifo_mode' => 'strict'],
            ]);
            DB::table('products')->insert(['id' => 1, 'customer_id' => 1, 'fifo_mode' => 'calendar_week']);
            DB::table('picks')->insert(['product_id' => 1, 'fifo_mode_snapshot' => 'calendar_week', 'fifo_group_key' => 'week:2026-42']);
            $before = (array) DB::table('picks')->sole();
            $migration = require database_path('migrations/2026_11_11_113105_add_fifo_arrival_window_configuration.php');
            $migration->up();
            $this->assertSame(['arrival_window', 'fefo', 'strict'], DB::table('customers')->orderBy('id')->pluck('fifo_mode')->all());
            $this->assertSame('arrival_window', DB::table('products')->value('fifo_mode'));
            DB::table('customers')->insert(['id' => 4]);
            $this->assertSame('arrival_window', DB::table('customers')->where('id', 4)->value('fifo_mode'));
            DB::table('settings')->insert(['id' => 1]);
            $this->assertSame(7, DB::table('settings')->value('fifo_tolerance_days'));
            $this->assertSame($before, (array) DB::table('picks')->sole());
            $migration->down();
            $this->assertSame($before, (array) DB::table('picks')->sole());
        } finally {
            DB::setDefaultConnection($original);
            DB::purge('fifo_migration');
        }
    }
}
