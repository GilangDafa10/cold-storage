<?php

namespace Tests\Feature;

use App\CageStatus;
use App\Filament\Pages\Pengaturan;
use App\Filament\Resources\CustomerResource\Pages\ListCustomers;
use App\Models\Cage;
use App\Models\CageAsset;
use App\Models\Customer;
use App\Models\CustomerSpeedReview;
use App\Models\InboundOrder;
use App\Models\OutboundOrder;
use App\Models\PalletType;
use App\Models\Pick;
use App\Models\Product;
use App\Models\Setting;
use App\Models\User;
use App\Services\CustomerOutboundSpeedService;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class CustomerOutboundSpeedReviewTest extends TestCase
{
    use RefreshDatabase;

    private User $supervisor;

    private Customer $customer;

    private int $sequence = 0;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2026-11-12 10:00:00', 'Asia/Jakarta'));
        $this->actingAs($this->supervisor = User::factory()->supervisor()->create());
        $this->customer = Customer::create(['kode' => 'SPEED', 'nama' => 'PT Kecepatan Keluar', 'outbound_speed' => 'medium']);
    }

    private function exit(string $date = '2026-10-20 12:00:00', float $age = 10, float $kg = 100, ?OutboundOrder $order = null): Pick
    {
        $n = ++$this->sequence;
        $entered = Carbon::parse($date)->subSeconds((int) ($age * 86400));
        $product = Product::firstOrCreate(['customer_id' => $this->customer->id, 'kode' => 'SPEED'], ['deskripsi' => 'Barang', 'uom' => 'kg']);
        $pallet = PalletType::firstOrCreate(['nama' => 'Speed Pallet'], ['tare_kg' => 20]);
        $asset = CageAsset::create(['kode' => 'SPD-'.$n, 'barcode' => 'SPD-'.$n, 'pallet_type_id' => $pallet->id]);
        $in = InboundOrder::create(['customer_id' => $this->customer->id, 'tanggal' => $entered->toDateString()]);
        $cage = Cage::create(['cage_asset_id' => $asset->id, 'customer_id' => $this->customer->id, 'product_id' => $product->id,
            'inbound_id' => $in->id, 'pallet_type_id' => $pallet->id, 'gross_kg' => $kg + 20, 'tare_kg' => 20, 'net_kg' => $kg,
            'jumlah_dus_awal' => 10, 'jumlah_dus_sisa' => 10, 'lot_no' => 'SPD-'.$n, 'tgl_masuk' => $entered, 'status' => CageStatus::STORED]);
        $order ??= OutboundOrder::create(['customer_id' => $this->customer->id, 'tanggal' => Carbon::parse($date)->toDateString()]);

        $line = $order->lines()->firstOrCreate(['product_id' => $product->id], ['qty_diminta' => $kg, 'uom' => 'kg']);

        return Pick::create(['outbound_line_id' => $line->id, 'outbound_id' => $order->id, 'cage_id' => $cage->id, 'dus_rencana' => 1, 'dus_aktual' => 1,
            'net_kg_keluar' => $kg, 'picked_at' => Carbon::parse($date)->subMinutes(5), 'gateout_at' => $date]);
    }

    private function generate(): CustomerSpeedReview
    {
        app(CustomerOutboundSpeedService::class)->generate($this->supervisor);

        return CustomerSpeedReview::where('customer_id', $this->customer->id)->latest('id')->firstOrFail();
    }

    public function test_twelve_shipments_in_ninety_days_suggest_fast_without_changing_manual_class(): void
    {
        for ($i = 0; $i < 12; $i++) {
            $this->exit();
        }
        $review = $this->generate();
        $this->assertSame('2026-08-03', $review->period_start->toDateString());
        $this->assertSame('2026-10-31', $review->period_end->toDateString());
        $this->assertSame(12, $review->outbound_count);
        $this->assertSame(4.0, $review->outbounds_per_month);
        $this->assertSame('fast', $review->suggested_speed);
        $this->assertSame('medium', $this->customer->fresh()->outbound_speed);
    }

    public function test_only_actual_exits_in_the_closed_window_count_and_one_order_is_one_shipment(): void
    {
        $pick = $this->exit('2026-08-03 00:00:00');
        $this->exit('2026-08-03 00:00:00', order: $pick->outboundOrder);
        $this->exit('2026-08-02 23:59:59');
        $this->exit('2026-11-01 00:00:00');
        $pending = $this->exit();
        $pending->update(['gateout_at' => null]);
        $review = $this->generate();
        $this->assertSame(1, $review->outbound_count);
        $this->assertSame('medium', $review->suggested_speed);
    }

    public function test_long_storage_infrequent_shipments_suggest_slow_and_average_is_weighted_by_kg(): void
    {
        $this->exit(age: 100, kg: 90);
        $this->exit(age: 200, kg: 10);
        $review = $this->generate();
        $this->assertSame('slow', $review->suggested_speed);
        // tgl_masuk is a date column, so the noon exit adds half a day.
        $this->assertEqualsWithDelta(110.5, $review->average_storage_days, 0.001);
    }

    public function test_no_history_leaves_manual_class_and_does_not_suggest_slow(): void
    {
        $review = $this->generate();
        $this->assertSame('insufficient', $review->status);
        $this->assertNull($review->suggested_speed);
        $this->assertSame('medium', $this->customer->fresh()->outbound_speed);
        $this->assertSame(0, app(CustomerOutboundSpeedService::class)->generate($this->supervisor));
    }

    public function test_approval_changes_class_once_and_monthly_rerun_preserves_decision(): void
    {
        $this->exit(age: 120);
        $review = $this->generate();
        $service = app(CustomerOutboundSpeedService::class);
        $service->decide($this->customer, $review->id, true, $this->supervisor);
        $this->assertSame('slow', $this->customer->fresh()->outbound_speed);
        $this->assertSame('approved', $review->fresh()->status);
        $this->assertSame($this->supervisor->id, $review->fresh()->reviewed_by);
        $this->assertSame(0, $service->generate($this->supervisor));
        $this->assertDatabaseHas('activity_logs', ['aksi' => 'customer.speed_reviewed']);
        $this->expectException(ValidationException::class);
        $service->decide($this->customer, $review->id, true, $this->supervisor);
    }

    public function test_dismissal_keeps_current_class_and_new_month_has_a_new_review(): void
    {
        $this->exit(age: 120);
        $review = $this->generate();
        app(CustomerOutboundSpeedService::class)->decide($this->customer, $review->id, false, $this->supervisor);
        $this->assertSame('medium', $this->customer->fresh()->outbound_speed);
        $this->assertSame('dismissed', $review->fresh()->status);
        $this->travelTo(Carbon::parse('2026-12-01 01:05:00', 'Asia/Jakarta'));
        $this->assertNotSame($review->id, $this->generate()->id);
        $this->assertSame(2, CustomerSpeedReview::count());
    }

    public function test_manual_change_since_calculation_requires_recalculation_before_approval(): void
    {
        $this->exit(age: 120);
        $review = $this->generate();
        $this->customer->update(['outbound_speed' => 'fast']);
        try {
            app(CustomerOutboundSpeedService::class)->decide($this->customer, $review->id, true, $this->supervisor);
            $this->fail('Stale suggestion approved');
        } catch (ValidationException) {
            $this->assertSame('fast', $this->customer->fresh()->outbound_speed);
        }
        $updated = $this->generate();
        $this->assertSame($review->id, $updated->id);
        $this->assertSame('fast', $updated->baseline_speed);
        app(CustomerOutboundSpeedService::class)->decide($this->customer, $updated->id, true, $this->supervisor);
        $this->assertSame('slow', $this->customer->fresh()->outbound_speed);
    }

    public function test_admin_forklift_and_gate_cannot_calculate_or_approve(): void
    {
        $this->exit(age: 120);
        $review = $this->generate();
        foreach ([User::factory()->admin()->create(), User::factory()->forkliftDriver()->create(), User::factory()->gateSecurity()->create()] as $user) {
            foreach ([fn () => app(CustomerOutboundSpeedService::class)->generate($user), fn () => app(CustomerOutboundSpeedService::class)->decide($this->customer, $review->id, true, $user)] as $operation) {
                try {
                    $operation();
                    $this->fail('Unauthorized decision');
                } catch (HttpException $e) {
                    $this->assertSame(403, $e->getStatusCode());
                }
            }
        }
    }

    public function test_settings_change_the_window_and_thresholds_and_reject_invalid_values(): void
    {
        Setting::current()->update(['speed_history_days' => 30, 'speed_fast_monthly' => 1, 'speed_slow_monthly' => 0.5, 'speed_fast_days' => 20, 'speed_slow_days' => 100]);
        $this->exit(age: 10);
        $review = $this->generate();
        $this->assertSame(30, $review->history_days);
        $this->assertSame('fast', $review->suggested_speed);
        $this->assertSame('2026-10-02', $review->period_start->toDateString());
        $this->expectException(ValidationException::class);
        Setting::current()->update(['speed_history_days' => 0]);
    }

    public function test_supervisor_approves_using_customer_table_and_admin_cannot_mount_action(): void
    {
        $this->exit(age: 120);
        $review = $this->generate();
        Livewire::test(ListCustomers::class)->assertCanSeeTableRecords([$this->customer])
            ->callTableAction('reviewSpeed', $this->customer, ['review_id' => $review->id, 'decision' => 'approve'])->assertHasNoTableActionErrors();
        $this->assertSame('slow', $this->customer->fresh()->outbound_speed);
        $this->actingAs(User::factory()->admin()->create());
        Livewire::test(ListCustomers::class)->assertTableActionHidden('reviewSpeed', $this->customer);
    }

    public function test_command_and_monthly_schedule_only_produce_suggestions(): void
    {
        $this->exit(age: 120);
        $this->artisan('customers:review-outbound-speed')->assertSuccessful();
        $this->assertSame('medium', $this->customer->fresh()->outbound_speed);
        $event = collect(app(Schedule::class)->events())->first(fn ($event) => str_contains($event->command ?? '', 'customers:review-outbound-speed'));
        $this->assertSame('0 1 1 * *', $event->expression);
        $this->assertSame('Asia/Jakarta', $event->timezone);
        Livewire::test(Pengaturan::class)->assertSee('Saran Kecepatan Keluar');
    }

    public function test_manual_class_change_while_review_modal_is_open_is_visible_and_does_not_apply_stale_advice(): void
    {
        $this->exit(age: 120);
        $review = $this->generate();
        $page = Livewire::test(ListCustomers::class)->mountTableAction('reviewSpeed', $this->customer);
        $this->customer->update(['outbound_speed' => 'fast']);
        $page->setTableActionData(['review_id' => $review->id, 'decision' => 'approve'])->callMountedTableAction()
            ->assertNotified('Kecepatan pelanggan telah diubah manual. Hitung ulang saran sebelum menyetujui.');
        $this->assertSame('fast', $this->customer->fresh()->outbound_speed);
        $this->assertSame('pending', $review->fresh()->status);
    }
}
