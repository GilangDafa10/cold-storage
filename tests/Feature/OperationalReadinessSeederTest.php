<?php

namespace Tests\Feature;

use App\CageStatus;
use App\Filament\Pages\Dashboard;
use App\Filament\Pages\InboundData;
use App\Filament\Pages\InboundWork;
use App\Filament\Pages\LaporanGrafik;
use App\Filament\Pages\LaporanStockByLocation;
use App\Filament\Pages\LogAktivitas;
use App\Filament\Pages\OutboundData;
use App\Filament\Pages\OutboundWork;
use App\Filament\Pages\RoomMap;
use App\Filament\Pages\WarehouseStock;
use App\Filament\Widgets\OperationalOverviewWidget;
use App\Filament\Widgets\RevenueChartWidget;
use App\Models\ActivityLog;
use App\Models\Cage;
use App\Models\CageAsset;
use App\Models\CageLocationMovement;
use App\Models\Customer;
use App\Models\InboundOrder;
use App\Models\Invoice;
use App\Models\Location;
use App\Models\OutboundOrder;
use App\Models\PalletType;
use App\Models\Pick;
use App\Models\PickIssue;
use App\Models\StockMovement;
use App\Models\SundryCharge;
use App\Models\User;
use App\Services\HomeSummaryService;
use App\Services\InvoiceGenerationService;
use App\Services\OperationalDataQuery;
use App\Services\PartialPickService;
use Database\Seeders\OperationalReadinessSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use RuntimeException;
use Tests\TestCase;

class OperationalReadinessSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_complete_dataset_is_balanced_preserves_existing_records_and_is_idempotent(): void
    {
        $this->travelTo(Carbon::parse('2026-11-20 14:00:00', config('app.timezone')));
        $supervisor = User::factory()->supervisor()->create();
        $driver = User::factory()->forkliftDriver()->create();
        $this->actingAs($supervisor);
        $existing = Customer::create(['kode' => 'REAL', 'nama' => 'Pelanggan yang sudah ada']);
        $order = InboundOrder::create(['no' => 'REAL-IN', 'customer_id' => $existing->id, 'tanggal' => today(), 'status' => 'draft']);
        $before = [$supervisor->fresh()->getRawOriginal(), $driver->fresh()->getRawOriginal(), $existing->fresh()->getRawOriginal(), $order->fresh()->getRawOriginal()];
        $clock = now()->toIso8601String();

        app(OperationalReadinessSeeder::class)->run();

        $this->assertSame($before, [$supervisor->fresh()->getRawOriginal(), $driver->fresh()->getRawOriginal(), $existing->fresh()->getRawOriginal(), $order->fresh()->getRawOriginal()]);
        $this->assertSame($supervisor->id, auth()->id());
        $this->assertSame($clock, now()->toIso8601String());
        $this->assertSame(6, Customer::where('kode', 'like', 'KNT-%')->count());

        $this->assertSame(0, Location::where('chamber', 'like', 'KNT%')->count());
        foreach (Location::all() as $location) {
            $this->assertMatchesRegularExpression(Location::ROOM_NUMBER_PATTERN, $location->chamber);
            if (! $location->usesBlockLayout()) {
                $this->assertSame(Location::composeKode($location->chamber, $location->baris, $location->kolom), $location->kode);
            }
        }

        $this->assertSame(30, Invoice::count());
        $this->assertSame(['draft', 'lunas', 'terbit'], Invoice::distinct()->orderBy('status')->pluck('status')->all());
        $this->assertSame(['OUT', 'PARTIAL', 'PENDING', 'PICKED', 'STORED'], DB::table('cages')->distinct()->orderBy('status')->pluck('status')->all());
        $this->assertSame(6, CageLocationMovement::count());
        $this->assertSame(2, PickIssue::count());
        $this->assertSame(1, PickIssue::whereNull('resolved_at')->count());
        $this->assertGreaterThan(0, Pick::whereNull('picked_at')->count());
        $this->assertSame(3, Pick::whereNotNull('picked_at')->whereNull('gateout_at')->count());
        $this->assertGreaterThan(0, CageAsset::whereDoesntHave('cages')->where('kondisi', 'rusak')->count());
        foreach (Cage::with('stockMovements')->get() as $cage) {
            $in = $cage->stockMovements->where('tipe', 'IN');
            $out = $cage->stockMovements->where('tipe', 'OUT');
            $this->assertCount(1, $in);
            $this->assertSame((int) $cage->jumlah_dus_sisa, (int) ($in->sum('dus') - $out->sum('dus')));
            $this->assertEqualsWithDelta((float) $cage->net_kg, $in->sum('net_kg') - $out->sum('net_kg'), 0.01);
            if ($cage->status === CageStatus::OUT) {
                $this->assertNotNull($cage->tgl_keluar);
                $this->assertNull($cage->location_id);
            }
        }
        foreach (Location::withCount('occupyingCages')->get() as $location) {
            $this->assertLessThanOrEqual($location->kapasitas, $location->occupying_cages_count);
        }
        foreach (Invoice::with('lines')->get() as $invoice) {
            $this->assertGreaterThan(0, $invoice->total);
            $this->assertEqualsWithDelta((float) $invoice->subtotal, $invoice->lines->sum('jumlah'), 0.01);
        }

        $stats = app(OperationalOverviewWidget::class)->computeStats();
        foreach (['inbound', 'outbound', 'berat_masuk', 'berat_keluar'] as $key) {
            $this->assertGreaterThan(0, $stats[$key]['current'], $key);
        }
        $this->assertGreaterThan(0, $stats['sudah_expired']);
        $this->assertGreaterThan(0, $stats['mendekati_expiry']);
        $revenue = app(RevenueChartWidget::class);
        $revenue->filters = ['period' => '30d'];
        $this->assertGreaterThan(0, array_sum($revenue->computeTotals()));
        $preview = app(InvoiceGenerationService::class)->previewForCustomer(Customer::where('kode', 'KNT-04')->firstOrFail(), now());
        $this->assertNotEmpty($preview['lines'], 'A demo customer must have a populated current-month billing preview.');

        $this->assertSame(24, Location::whereNotNull('block')->count());
        $this->assertSame(18, SundryCharge::count());
        $this->assertGreaterThan(0, OutboundOrder::where('dock_finalization', true)->count());
        $this->assertGreaterThan(0, Cage::awaitingSkuCompletion()->count());
        $this->assertGreaterThan(0, CageAsset::whereDoesntHave('cages')->where('kondisi', 'baik')->count());
        $summary = app(HomeSummaryService::class)->snapshot();
        foreach (['waiting_putaway', 'waiting_loading', 'warning_cages', 'late_exits', 'warnings', 'occupancy', 'occupancy_locations', 'occupancy_empty_locations', 'occupancy_occupied_locations'] as $key) {
            $this->assertGreaterThan(0, $summary[$key], $key);
        }
        $this->assertSame(0, $summary['occupancy_unlimited_locations']);
        $this->assertSame('capacity', $summary['occupancy_mode']);
        foreach ([
            Dashboard::class,
            InboundData::class,
            OutboundData::class,
            WarehouseStock::class,
            RoomMap::class,
            LaporanStockByLocation::class,
            LaporanGrafik::class,
            LogAktivitas::class,
        ] as $page) {
            $this->get($page::getUrl())->assertOk();
        }
        $outbound = OutboundOrder::where('dock_finalization', true)->latest('id')->firstOrFail();
        $row = OperationalDataQuery::outbound()->where('order_id', $outbound->id)->firstOrFail();
        Livewire::test(OutboundData::class)
            ->mountAction('editDataOrder', ['row' => $row->id])->assertActionMounted('editDataOrder')
            ->assertActionDataSet(['customer_id' => $outbound->customer_id]);
        $this->get(OutboundWork::getUrl(['order' => $outbound->id]))->assertOk()->assertSee('Wrapping Palet');
        $cage = Cage::where('status', CageStatus::PENDING)->whereHas('product', fn ($q) => $q->where('is_temporary', false))->latest('id')->firstOrFail();
        $this->get(InboundWork::getUrl(['order' => $cage->inbound_id]))->assertOk();
        $this->get(route('inbound-cages.label', $cage))->assertOk();
        $this->get(route('invoices.print', Invoice::where('status', 'terbit')->firstOrFail()))->assertOk();

        $tables = ['customers', 'products', 'locations', 'cages', 'cage_assets', 'inbound_orders', 'outbound_orders', 'picks', 'stock_movements', 'invoices', 'invoice_lines', 'activity_logs', 'pick_issues'];
        $snapshot = fn () => collect($tables)->mapWithKeys(fn ($table) => [$table => DB::table($table)->orderBy('id')->get()->toJson()])->all();
        $data = $snapshot();
        app(OperationalReadinessSeeder::class)->run();
        $this->assertSame($data, $snapshot());
    }

    public function test_failure_rolls_back_the_entire_dataset_and_restores_clock_and_authentication(): void
    {
        $this->travelTo(Carbon::parse('2026-11-20 14:00:00', config('app.timezone')));
        $user = User::factory()->supervisor()->create();
        $this->actingAs($user);
        $clock = now()->toIso8601String();
        $this->mock(PartialPickService::class)->shouldReceive('execute')->once()->andThrow(new RuntimeException('Simulated seed failure'));
        try {
            app(OperationalReadinessSeeder::class)->run();
            $this->fail('The seeder must propagate a failure.');
        } catch (RuntimeException $exception) {
            $this->assertSame('Simulated seed failure', $exception->getMessage());
        }

        foreach ([Customer::class, PalletType::class, CageAsset::class, Cage::class, InboundOrder::class, StockMovement::class, ActivityLog::class] as $model) {
            $this->assertSame(0, $model::count(), $model);
        }
        $this->assertSame($clock, now()->toIso8601String());
        $this->assertSame($user->id, auth()->id());
    }
}
