<?php

namespace Tests\Feature;

use App\CageStatus;
use App\FifoMode;
use App\Filament\Pages\ScanPick;
use App\Models\ActivityLog;
use App\Models\Cage;
use App\Models\CageAsset;
use App\Models\Customer;
use App\Models\InboundOrder;
use App\Models\Location;
use App\Models\OutboundLine;
use App\Models\OutboundOrder;
use App\Models\PalletType;
use App\Models\Pick;
use App\Models\Product;
use App\Models\StockMovement;
use App\Models\User;
use App\Services\FifoService;
use App\Services\PartialPickService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class StockReservationTest extends TestCase
{
    use RefreshDatabase;

    private Customer $customer;

    private Product $product;

    private PalletType $pallet;

    private InboundOrder $inbound;

    protected function setUp(): void
    {
        parent::setUp();
        $this->actingAs(User::factory()->admin()->create());
        $this->customer = Customer::create(['kode' => 'F07', 'nama' => 'Uji Reservasi', 'fifo_mode' => FifoMode::STRICT]);
        $this->product = Product::create(['customer_id' => $this->customer->id, 'kode' => 'F07-SKU', 'deskripsi' => 'Uji', 'uom' => 'dus', 'berat_per_dus' => 10]);
        $this->pallet = PalletType::create(['nama' => 'F07', 'tare_kg' => 20]);
        $this->inbound = InboundOrder::create(['customer_id' => $this->customer->id, 'tanggal' => today()]);
    }

    private function cage(array $attributes = []): Cage
    {
        $code = 'F07-'.(CageAsset::count() + 1);
        $asset = CageAsset::create(['kode' => $code, 'barcode' => $code, 'pallet_type_id' => $this->pallet->id]);
        $location = Location::create(['kode' => $code, 'chamber' => 'F07']);

        return Cage::create(array_merge([
            'cage_asset_id' => $asset->id, 'inbound_id' => $this->inbound->id,
            'customer_id' => $this->customer->id, 'product_id' => $this->product->id,
            'pallet_type_id' => $this->pallet->id, 'jumlah_dus_awal' => 10, 'jumlah_dus_sisa' => 10,
            'gross_kg' => 120, 'tare_kg' => 20, 'net_kg' => 100, 'lot_no' => 'F07',
            'status' => CageStatus::STORED, 'stock_status' => 'Normal',
            'tgl_masuk' => today()->subDay(), 'placed_at' => now(), 'location_id' => $location->id,
        ], $attributes));
    }

    private function order(int $dus, ?OutboundOrder $order = null): OutboundOrder
    {
        $order ??= OutboundOrder::create(['customer_id' => $this->customer->id, 'tanggal' => today(), 'status' => 'proses']);
        OutboundLine::create(['outbound_id' => $order->id, 'product_id' => $this->product->id, 'qty_diminta' => $dus, 'uom' => 'dus']);

        return $order;
    }

    private function reserve(Cage $cage, int $dus, ?OutboundOrder $order = null): Pick
    {
        $order = $this->order($dus, $order);

        return Pick::create(['outbound_id' => $order->id, 'outbound_line_id' => $order->lines()->latest('id')->value('id'), 'cage_id' => $cage->id, 'dus_rencana' => $dus]);
    }

    public function test_sequential_orders_only_allocate_unreserved_stock(): void
    {
        $cage = $this->cage();
        $first = $this->order(8);
        $second = $this->order(5);
        app(FifoService::class)->generatePickList($first);

        $result = app(FifoService::class)->generatePickList($second);

        $this->assertSame(8, (int) $first->picks()->sum('dus_rencana'));
        $this->assertSame(2, $result['lines'][0]['allocated_dus']);
        $this->assertSame(3, $result['lines'][0]['shortage_dus']);
        $this->assertSame(10, (int) $cage->picks()->sum('dus_rencana'));
        $this->assertSame(10, $cage->fresh()->jumlah_dus_sisa);
    }

    public static function exhaustedReservations(): array
    {
        return ['fully reserved' => [10], 'legacy overallocated' => [16]];
    }

    #[DataProvider('exhaustedReservations')]
    public function test_fully_reserved_and_legacy_overallocated_stock_is_not_promised_again(int $reserved): void
    {
        $cage = $this->cage();
        $pick = $this->reserve($cage, $reserved);
        $before = $pick->fresh()->getAttributes();
        $order = $this->order(5);

        $result = app(FifoService::class)->generatePickList($order);

        $this->assertSame(0, $result['lines'][0]['allocated_dus']);
        $this->assertSame(5, $result['lines'][0]['shortage_dus']);
        $this->assertSame(0, $order->picks()->count());
        $this->assertSame($before, $pick->fresh()->getAttributes());
    }

    public function test_regenerate_releases_all_own_pending_lines_before_reallocating_and_never_duplicates(): void
    {
        $cage = $this->cage();
        $order = $this->order(6);
        $this->order(4, $order);
        $lines = $order->lines()->orderBy('id')->get();
        Pick::create(['outbound_id' => $order->id, 'outbound_line_id' => $lines[0]->id, 'cage_id' => $cage->id, 'dus_rencana' => 1]);
        Pick::create(['outbound_id' => $order->id, 'outbound_line_id' => $lines[1]->id, 'cage_id' => $cage->id, 'dus_rencana' => 9]);

        foreach (range(1, 2) as $run) {
            $result = app(FifoService::class)->generatePickList($order);
            $this->assertSame([6, 4], array_column($result['lines'], 'allocated_dus'));
            $this->assertSame([0, 0], array_column($result['lines'], 'shortage_dus'));
            $this->assertSame(10, (int) $cage->picks()->sum('dus_rencana'));
            $this->assertSame(2, $order->picks()->count());
        }
    }

    public function test_same_sku_lines_cannot_overallocate_and_other_order_reservations_are_preserved(): void
    {
        $cage = $this->cage();
        $other = $this->reserve($cage, 2);
        $order = $this->order(6);
        $this->order(6, $order);

        $result = app(FifoService::class)->generatePickList($order);

        $this->assertSame([6, 2], array_column($result['lines'], 'allocated_dus'));
        $this->assertSame([0, 4], array_column($result['lines'], 'shortage_dus'));
        $this->assertSame(2, $other->fresh()->dus_rencana);
        $this->assertSame(10, (int) $cage->picks()->sum('dus_rencana'));
    }

    public function test_regenerate_keeps_actual_pick_and_does_not_subtract_it_from_physical_stock_twice(): void
    {
        $cage = $this->cage();
        $pick = $this->reserve($cage, 8);
        app(PartialPickService::class)->execute($pick, 4, 80, auth()->user());
        $before = $pick->fresh()->getAttributes();

        $result = app(FifoService::class)->generatePickList($pick->outboundOrder);

        $this->assertSame(8, $result['lines'][0]['allocated_dus']);
        $this->assertSame(0, $result['lines'][0]['shortage_dus']);
        $this->assertSame($before, $pick->fresh()->getAttributes());
        $this->assertSame(4, (int) $cage->picks()->whereNull('picked_at')->sum('dus_rencana'));
        $this->assertSame(6, $cage->fresh()->jumlah_dus_sisa);
    }

    public function test_failure_mid_generate_restores_all_old_picks_warnings_and_draft_status(): void
    {
        $cage = $this->cage();
        $pick = $this->reserve($cage, 3);
        $order = $pick->outboundOrder;
        $order->update(['status' => 'draft']);
        $pick->outboundLine->update(['fifo_warning' => 'Peringatan lama']);
        $this->order(3, $order);
        $picksBefore = $order->picks()->orderBy('id')->get()->map->getAttributes()->all();
        $linesBefore = $order->lines()->orderBy('id')->get()->map->getAttributes()->all();
        $orderBefore = $order->getAttributes();
        $service = new class extends FifoService
        {
            private int $calls = 0;

            protected function generateForLine(OutboundLine $line, ?string $onDate = null, array $requiredCages = []): array
            {
                if (++$this->calls === 2) {
                    throw new \RuntimeException('forced-failure');
                }

                return parent::generateForLine($line, $onDate, $requiredCages);
            }
        };

        $error = null;
        try {
            $service->generatePickList($order);
        } catch (\RuntimeException $exception) {
            $error = $exception->getMessage();
        }

        $this->assertSame('forced-failure', $error);
        $this->assertSame($picksBefore, $order->picks()->orderBy('id')->get()->map->getAttributes()->all());
        $this->assertSame($linesBefore, $order->lines()->orderBy('id')->get()->map->getAttributes()->all());
        $this->assertSame($orderBefore, $order->fresh()->getAttributes());
    }

    public static function otherPickCases(): array
    {
        return ['other order full attempt' => [false, 10], 'same order full attempt' => [true, 10], 'other order partial attempt' => [false, 9]];
    }

    #[DataProvider('otherPickCases')]
    public function test_pick_cannot_consume_another_pending_picks_reservation(bool $sameOrder, int $actual): void
    {
        $cage = $this->cage();
        $pick = $this->reserve($cage, 8);
        $other = $this->reserve($cage, 2, $sameOrder ? $pick->outboundOrder : null);
        $pick->load('cage');
        $before = [$cage->fresh()->getAttributes(), $pick->fresh()->getAttributes(), $other->fresh()->getAttributes()];
        $movements = StockMovement::count();
        $logs = ActivityLog::count();
        $error = null;

        try {
            app(PartialPickService::class)->execute($pick, $actual, $actual === 10 ? null : 40, auth()->user());
        } catch (\RuntimeException $exception) {
            $error = $exception->getMessage();
        }

        $this->assertSame('stock-reserved', $error);
        $this->assertSame($before, [$cage->fresh()->getAttributes(), $pick->fresh()->getAttributes(), $other->fresh()->getAttributes()]);
        $this->assertSame($movements, StockMovement::count());
        $this->assertSame($logs, ActivityLog::count());

        app(PartialPickService::class)->execute($pick, 8, 40, auth()->user());
        $this->assertSame(2, $cage->fresh()->jumlah_dus_sisa);
        $this->assertNull($other->fresh()->picked_at);
        $this->assertSame(2, $other->fresh()->dus_rencana);
    }

    public function test_actual_can_exceed_plan_when_no_other_pick_reserves_the_stock(): void
    {
        $cage = $this->cage();
        $pick = $this->reserve($cage, 8);

        $result = app(PartialPickService::class)->execute($pick, 10, null, auth()->user());

        $this->assertSame(10, $result->dus_aktual);
        $this->assertSame(CageStatus::PICKED, $cage->fresh()->status);
    }

    public function test_picking_less_than_plan_releases_unused_reservation_without_double_subtraction(): void
    {
        $cage = $this->cage();
        $pick = $this->reserve($cage, 8);
        $other = $this->reserve($cage, 2);
        app(PartialPickService::class)->execute($pick, 4, 80, auth()->user());

        $result = app(FifoService::class)->generatePickList($this->order(5));

        $this->assertSame(4, $result['lines'][0]['allocated_dus']);
        $this->assertSame(1, $result['lines'][0]['shortage_dus']);
        $this->assertSame(2, $other->fresh()->dus_rencana);
        $this->assertSame(6, $cage->fresh()->jumlah_dus_sisa);
    }

    #[DataProvider('exhaustedReservations')]
    public function test_reserved_top_cage_stays_a_physical_blocker(int $reserved): void
    {
        $bottom = $this->cage(['placed_at' => now()->subHour()]);
        $top = $this->cage(['location_id' => $bottom->location_id]);
        $this->reserve($top, $reserved);
        $this->cage(['tgl_masuk' => today()]);

        $result = app(FifoService::class)->generatePickList($this->order(5));

        $this->assertSame(0, $result['lines'][0]['allocated_dus']);
        $this->assertSame(5, $result['lines'][0]['shortage_dus']);
        $this->assertNotNull($result['lines'][0]['fifo_warning']);
    }

    public function test_partially_reserved_top_only_allocates_free_dus_and_does_not_reveal_bottom(): void
    {
        $bottom = $this->cage(['placed_at' => now()->subHour()]);
        $top = $this->cage(['location_id' => $bottom->location_id]);
        $this->reserve($top, 8);
        $order = $this->order(5);

        $result = app(FifoService::class)->generatePickList($order);

        $this->assertSame(2, $result['lines'][0]['allocated_dus']);
        $this->assertSame(3, $result['lines'][0]['shortage_dus']);
        $this->assertNotNull($result['lines'][0]['fifo_warning']);
        $this->assertSame([$top->id], $order->picks()->pluck('cage_id')->all());
    }

    public function test_fully_reserved_old_group_allows_accessible_newer_group_without_reusing_old_stock(): void
    {
        $old = $this->cage();
        $this->reserve($old, 10);
        $new = $this->cage(['tgl_masuk' => today()]);
        $order = $this->order(5);

        $result = app(FifoService::class)->generatePickList($order);

        $this->assertSame(5, $result['lines'][0]['allocated_dus']);
        $this->assertSame([$new->id], $order->picks()->pluck('cage_id')->all());
    }

    public function test_reserved_stock_does_not_appear_as_an_expiry_alternative(): void
    {
        $selected = $this->cage(['expiry_date' => today()->addDays(30)]);
        $alternative = $this->cage(['expiry_date' => today()->addDay()]);
        $this->reserve($alternative, 10);

        $this->assertNull(app(FifoService::class)->nearestExpiryAlternative($selected, $this->customer->id, $this->product->id));
    }

    public function test_ui_rejects_actual_quantity_that_would_consume_a_reservation_created_after_scan(): void
    {
        $cage = $this->cage();
        $pick = $this->reserve($cage, 8);
        $component = Livewire::test(ScanPick::class)
            ->call('scan', $cage->cage_id)
            ->assertSet('step', 'confirm-dus');
        $this->reserve($cage, 2);

        $component->set('dusAktual', 10)->call('confirmDus')->call('savePick')
            ->assertSet('status', 'error')
            ->assertSet('step', 'cage')
            ->assertSet('message', 'Pengambilan ditolak karena sebagian stok cage sudah dialokasikan ke pick lain. Kurangi jumlah pengambilan atau hubungi admin untuk meninjau pick list.')
            ->assertDispatched('scan-fed-back', status: 'error');

        $this->assertNull($pick->fresh()->picked_at);
        $this->assertSame(10, $cage->fresh()->jumlah_dus_sisa);
        $this->assertDatabaseCount('stock_movements', 0);
        $this->assertDatabaseCount('activity_logs', 0);
    }

    public static function changedPickSteps(): array
    {
        return ['confirm quantity' => [false], 'confirm reweigh' => [true]];
    }

    #[DataProvider('changedPickSteps')]
    public function test_ui_handles_a_pick_replaced_by_regeneration_without_404_or_type_error(bool $reweigh): void
    {
        $cage = $this->cage();
        $pick = $this->reserve($cage, 8);
        $component = Livewire::test(ScanPick::class)->call('scan', $cage->cage_id);
        if ($reweigh) {
            $component->call('confirmDus')->call('savePick')->assertSet('step', 'reweigh')->set('grossBaru', 40);
        }
        app(FifoService::class)->generatePickList($pick->outboundOrder);

        $component->call($reweigh ? 'confirmReweigh' : 'confirmDus')->call('savePick')
            ->assertSet('status', 'error')->assertSet('step', 'cage')
            ->assertSet('message', 'Pick list sudah berubah. Pindai ulang cage dan coba lagi.');

        $this->assertDatabaseMissing('picks', ['id' => $pick->id]);
        $this->assertSame(10, $cage->fresh()->jumlah_dus_sisa);
        $this->assertDatabaseCount('stock_movements', 0);
    }

    public function test_fifo_reservation_queries_are_batched_not_one_per_cage(): void
    {
        $cage = $this->cage();
        $this->reserve($cage, 2);
        DB::enableQueryLog();
        try {
            foreach ([1, 10] as $count) {
                if ($count === 10) {
                    foreach (range(1, 9) as $index) {
                        $this->reserve($this->cage(), 2);
                    }
                }
                DB::flushQueryLog();
                $plan = app(FifoService::class)->pickPlan($this->customer->id, $this->product->id);
                $reservationQueries = collect(DB::getQueryLog())->filter(fn ($query) => str_contains($query['query'], 'from "picks"'));
                $this->assertCount(1, $reservationQueries);
                $this->assertCount($count, $plan['cages']);
            }
        } finally {
            DB::disableQueryLog();
        }
    }
}
