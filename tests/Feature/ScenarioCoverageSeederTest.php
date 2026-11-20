<?php

namespace Tests\Feature;

use App\CageStatus;
use App\Filament\Pages\OutboundWork;
use App\Models\ActivityLog;
use App\Models\Cage;
use App\Models\Customer;
use App\Models\Invoice;
use App\Models\Location;
use App\Models\Pick;
use App\Models\StockMovement;
use App\Models\SundryCharge;
use App\Models\User;
use App\Services\AdminDockService;
use App\Services\CreateInboundCage;
use App\Services\InboundIntakeService;
use App\Services\PdaPickService;
use App\Services\PdaPutawayService;
use Database\Seeders\OperationalReadinessSeeder;
use Database\Seeders\ScenarioCoverageSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class ScenarioCoverageSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_cases_have_valid_starting_states_can_progress_and_are_idempotent(): void
    {
        $this->travelTo(Carbon::parse('2026-11-20 14:00:00', 'Asia/Jakarta'));
        $supervisor = User::factory()->supervisor()->create();
        $driver = User::factory()->forkliftDriver()->create();
        $this->actingAs($supervisor);
        app(OperationalReadinessSeeder::class)->run();
        $beforeUsers = User::orderBy('id')->get()->map->getRawOriginal()->all();
        $seeder = app(ScenarioCoverageSeeder::class);
        $seeder->run();
        $log = ActivityLog::where('aksi', ScenarioCoverageSeeder::MARKER)->sole();
        $cases = $log->metadata['cases'];
        $this->assertGreaterThanOrEqual(55, count($cases));
        $this->assertSame($beforeUsers, User::whereIn('id', [$supervisor->id, $driver->id])->orderBy('id')->get()->map->getRawOriginal()->all());
        foreach ($cases as $case) {
            foreach ([$case['record'], ...$case['related']] as $ref) {
                $this->assertNotNull($ref['model']::find($ref['id']), $case['key']);
            }
            $this->assertNotEmpty($case['steps']);
            $this->assertNotEmpty($case['expected']);
        }
        $resolve = fn (string $key) => $cases[$key]['record']['model']::findOrFail($cases[$key]['record']['id']);
        $room = User::where('username', 'arif.kamar')->sole();
        $dock = User::where('username', 'dimas.dock')->sole();
        $peer = User::where('username', 'yusuf.kamar')->sole();
        foreach ($seeder->credentials as $account) {
            $user = User::where('username', $account['username'])->sole();
            $this->assertTrue(Hash::check($account['password'], $user->password));
            $this->assertTrue(Hash::check($account['pin'], $user->pda_pin));
        }
        $this->assertSame(0, Pick::whereIn('pda_user_id', [$room->id, $dock->id, $peer->id])->whereNotNull('pda_device_id')->whereNull('gateout_at')->count());
        $this->assertSame(0, Cage::whereIn('putaway_user_id', [$room->id, $dock->id])->whereNotNull('putaway_claim_token')->count());
        foreach (['OUT-room', 'OUT-dock', 'OUT-weigh', 'OUT-return', 'OUT-load', 'OUT-done_full', 'OUT-done_partial', 'OUT-issue'] as $key) {
            $pick = $resolve($key)->picks()->sole();
            $this->assertTrue($pick->outboundOrder->zoned_workflow);
            $this->get(OutboundWork::getUrl(['order' => $pick->outbound_id]))->assertOk();
            match ($key) {
                'OUT-room' => $this->assertNull($pick->room_prepared_at),
                'OUT-dock', 'OUT-weigh' => $this->assertNotNull($pick->room_prepared_at),
                'OUT-return' => $this->assertNotNull($pick->cage->return_pending_at),
                'OUT-load' => $this->assertNotNull($pick->admin_weighed_at),
                'OUT-done_full', 'OUT-done_partial' => $this->assertNotNull($pick->gateout_at),
                'OUT-issue' => $this->assertTrue($pick->issues()->whereNull('resolved_at')->exists()),
            };
        }
        $kg = $resolve('OUT-KG')->picks()->sole();
        $this->assertNull($kg->cage->jumlah_dus_sisa);
        $this->assertEquals(275.25, $kg->cage->net_kg);
        $this->assertEquals(75.25, $kg->net_kg_keluar);
        $this->assertEquals(250, $resolve('OUT-TON')->picks()->sum('net_kg_rencana'));
        $this->assertCount(2, $resolve('OUT-MIX')->picks);
        $this->assertTrue($resolve('BILL-REVIEW')->picks()->sole()->gateout_invoice_review);
        $this->assertGreaterThan(0, SundryCharge::whereNotNull('invoice_line_id')->count());
        $this->assertNotNull($resolve('MD-01')->fresh());
        $this->assertEquals(25, $resolve('IN-03')->tare_kg);
        $this->assertEquals(470, $resolve('IN-03')->net_kg);
        foreach (Cage::whereIn('customer_id', $log->metadata['customer_ids'])->with('stockMovements')->get() as $cage) {
            $in = $cage->stockMovements->where('tipe', 'IN');
            $out = $cage->stockMovements->where('tipe', 'OUT');
            $this->assertEqualsWithDelta((float) $cage->net_kg, $in->sum('net_kg') - $out->sum('net_kg'), .01);
            if ($cage->jumlah_dus_sisa !== null) {
                $this->assertEquals($cage->jumlah_dus_sisa, $in->sum('dus') - $out->sum('dus'));
            }
            if ($cage->status === CageStatus::OUT) {
                $this->assertNull($cage->location_id);
            }
        }
        foreach (Invoice::whereIn('customer_id', $log->metadata['customer_ids'])->with('lines')->get() as $invoice) {
            $this->assertEqualsWithDelta((float) $invoice->subtotal, $invoice->lines->sum('jumlah'), .01);
            $this->assertEqualsWithDelta((float) $invoice->total, (float) $invoice->subtotal - (float) $invoice->diskon + (float) $invoice->ppn, .01);
        }
        foreach (Location::withCount('occupyingCages')->get() as $location) {
            if ($location->kapasitas !== null) {
                $this->assertLessThanOrEqual($location->kapasitas, $location->occupying_cages_count);
            }
        }
        $tables = ['customers', 'products', 'cages', 'locations', 'stock_movements', 'picks', 'forklift_events', 'putaway_events', 'invoices', 'invoice_lines', 'sundry_charges', 'users', 'activity_logs'];
        $snapshot = fn () => collect($tables)->mapWithKeys(fn ($t) => [$t => DB::table($t)->orderBy('id')->get()->toJson()])->all();
        $before = $snapshot();
        app(ScenarioCoverageSeeder::class)->run();
        $this->assertSame($before, $snapshot());
        // Replay actual saved events; each must be accepted without changing stock or accounting.
        $before = $snapshot();
        foreach ($log->metadata['events'] as $saved) {
            $user = User::findOrFail($saved['user_id']);
            $this->actingAs($user);
            if (($saved['kind'] ?? null) === 'intake') {
                $this->assertSame($saved['cage_id'], app(InboundIntakeService::class)->store(null, $saved['payload'], $user, $saved['token'])->id);
            } elseif ($saved['model'] === Cage::class) {
                app(PdaPutawayService::class)->synchronize(Cage::findOrFail($saved['id']), $user, $saved['payload']);
            } else {
                app(PdaPickService::class)->synchronize(Pick::findOrFail($saved['id']), $user, $saved['payload']);
            }
        }
        $this->assertSame($before, $snapshot());
        // Drive a ready room task through both zones, including a competing operator attempt.
        $pick = $resolve('OUT-room')->picks()->sole();
        $service = app(PdaPickService::class);
        $device = (string) Str::uuid();
        $this->actingAs($room);
        $task = $service->claim($pick, $room, $device);
        try {
            $service->claim($pick, $peer, (string) Str::uuid());
            $this->fail('Competing claim accepted');
        } catch (ValidationException $e) {
            $this->assertNotEmpty($e->errors());
        }
        foreach ([$room, $dock] as $operator) {
            $this->actingAs($operator);
            $device = (string) Str::uuid();
            if ($operator->is($room)) {
                $device = $pick->fresh()->pda_device_id;
            }
            $task = $service->claim($pick->fresh(), $operator, $device);
            $service->synchronize($pick->fresh(), $operator, ['event_id' => (string) Str::uuid(), 'device_id' => $device,
                'claim_token' => $task['claim_token'], 'operation' => $task['finalization'], 'barcode' => $task['scan_code'],
                'quantity' => $task['planned'], 'unit' => $task['unit'], 'occurred_at' => now()->toISOString()]);
        }
        $this->assertSame(CageStatus::OUT, $pick->fresh()->cage->status);
        $this->assertSame(1, StockMovement::where('cage_id', $pick->cage_id)->where('tipe', 'OUT')->count());
        $this->actingAs($supervisor);
        $weigh = $resolve('OUT-weigh')->picks()->sole();
        app(AdminDockService::class)->weigh($weigh, 8, 340, $weigh->cage->receipt_number, null, $supervisor);
        $this->assertNotNull($weigh->fresh()->cage->return_pending_at);
    }

    public function test_failure_rolls_back_new_accounts_settings_and_transactions(): void
    {
        $this->travelTo(Carbon::parse('2026-11-20 14:00:00', 'Asia/Jakarta'));
        $supervisor = User::factory()->supervisor()->create();
        $this->actingAs($supervisor);
        $clock = now()->toISOString();
        $this->mock(CreateInboundCage::class)->shouldReceive('handle')->once()
            ->andThrow(new \RuntimeException('Fixture interruption'));
        try {
            app(ScenarioCoverageSeeder::class)->run();
            $this->fail('Expected failure');
        } catch (\RuntimeException $exception) {
            $this->assertSame('Fixture interruption', $exception->getMessage());
        }
        $this->assertSame(1, User::count());
        $this->assertSame(0, Customer::count());
        $this->assertSame(0, Cage::count());
        $this->assertSame(0, ActivityLog::count());
        $this->assertSame($clock, now()->toISOString());
        $this->assertSame($supervisor->id, auth()->id());
    }
}
