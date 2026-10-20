<?php

namespace Tests\Feature;

use App\CageStatus;
use App\Filament\Pages\RoomMap;
use App\Models\Customer;
use App\Models\InboundOrder;
use App\Models\Location;
use App\Models\User;
use App\Services\FloorLocationService;
use Database\Seeders\RoomMapDemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Tests\TestCase;

class RoomMapDemoSeederTest extends TestCase
{
    use RefreshDatabase;

    private const TABLES = ['users', 'customers', 'products', 'locations', 'pallet_types', 'cage_assets', 'inbound_orders', 'cages', 'stock_movements', 'activity_logs'];

    private function snapshot(): array
    {
        return collect(self::TABLES)->mapWithKeys(fn ($table) => [$table => DB::table($table)->orderBy('id')->get()->toJson()])->all();
    }

    public function test_map_dataset_is_balanced_preserves_existing_data_and_repeats_without_duplicates(): void
    {
        $actor = User::factory()->supervisor()->create();
        $previousUser = User::factory()->admin()->create();
        $this->actingAs($previousUser);
        $customer = Customer::create(['kode' => 'REAL', 'nama' => 'Pelanggan Lama']);
        $existing = Location::create(['kode' => 'A-OLD', 'chamber' => 'A', 'kapasitas' => 1, 'status' => 'normal']);
        $order = InboundOrder::create(['no' => 'REAL-IN', 'customer_id' => $customer->id, 'tanggal' => today(), 'status' => 'draft']);
        $before = [$customer->fresh()->getRawOriginal(), $existing->fresh()->getRawOriginal(), $order->fresh()->getRawOriginal()];

        app(RoomMapDemoSeeder::class)->run();

        $this->assertSame($before, [$customer->fresh()->getRawOriginal(), $existing->fresh()->getRawOriginal(), $order->fresh()->getRawOriginal()]);
        $this->assertSame($previousUser->id, auth()->id());
        $locations = Location::whereIn('chamber', ['1', '2', '3', '4'])->withCount('occupyingCages')->get();
        $this->assertCount(23, $locations);
        $this->assertCount(7, $locations->where('occupying_cages_count', '>', 0));
        $this->assertCount(16, $locations->where('occupying_cages_count', 0));
        $demoOrder = InboundOrder::where('asn_no', RoomMapDemoSeeder::ASN)->firstOrFail();
        $this->assertSame('selesai', $demoOrder->status);
        $cages = $demoOrder->cages()->with(['stockMovements', 'cageAsset.palletType'])->get();
        $this->assertCount(9, $cages);
        $this->assertSame(150, (int) $cages->sum('jumlah_dus_sisa'));
        foreach ($cages as $cage) {
            $this->assertSame(CageStatus::STORED, $cage->status);
            $this->assertCount(1, $cage->stockMovements);
            $movement = $cage->stockMovements->first();
            $this->assertSame('IN', $movement->tipe);
            $this->assertSame($actor->id, $movement->user_id);
            $this->assertEquals($cage->jumlah_dus_sisa, $movement->dus);
            $this->assertEquals($cage->net_kg, $movement->net_kg);
            $this->assertEquals((float) $cage->gross_kg - (float) $cage->tare_kg, (float) $cage->net_kg);
            $this->assertNotEmpty($cage->nomor_code);
        }
        $this->assertEqualsCanonicalizing(['wood', 'plastic', 'metal'], $cages->map(fn ($cage) => $cage->cageAsset->palletType->mapShape())->unique()->all());
        $stack = $locations->firstWhere('kode', '1-01-01')->occupyingCages()->orderBy('stack_position')->pluck('stack_position')->all();
        $this->assertSame([1, 2, 3], $stack);

        $this->actingAs($actor);
        $page = app(RoomMap::class);
        $data = collect($page->mapData())->whereIn('room', ['1', '2', '3', '4']);
        $this->assertCount(23, $data);
        $this->assertSame(9, $data->sum('count'));
        $this->assertEqualsCanonicalizing([1, 2, 3], $data->firstWhere('code', '1-01-01')['levels']);

        $snapshot = $this->snapshot();
        app(RoomMapDemoSeeder::class)->run();
        $this->assertSame($snapshot, $this->snapshot());
    }

    public function test_existing_floor_point_causes_atomic_rollback_without_reusing_it(): void
    {
        User::factory()->supervisor()->create();
        Location::create(['kode' => '4-04-02', 'chamber' => '4', 'baris' => '04', 'kolom' => 2, 'kapasitas' => 1]);
        $before = $this->snapshot();
        try {
            app(RoomMapDemoSeeder::class)->run();
            $this->fail('Existing map coordinates must not be reused.');
        } catch (RuntimeException $exception) {
            $this->assertStringContainsString('4-04-02', $exception->getMessage());
        }
        $this->assertSame($before, $this->snapshot());
        $this->assertNull(Auth::guard('web')->user());
    }

    public function test_service_failure_rolls_back_locations_stock_ledger_and_audit_and_restores_authentication(): void
    {
        $actor = User::factory()->supervisor()->create();
        $previousUser = User::factory()->admin()->create();
        $this->actingAs($previousUser);
        $before = $this->snapshot();
        $this->mock(FloorLocationService::class)->shouldReceive('place')->once()->andThrow(new RuntimeException('Simulated putaway failure'));
        try {
            app(RoomMapDemoSeeder::class)->run();
            $this->fail('Putaway failure must roll back the whole dataset.');
        } catch (RuntimeException $exception) {
            $this->assertSame('Simulated putaway failure', $exception->getMessage());
        }
        $this->assertSame($before, $this->snapshot());
        $this->assertSame($previousUser->id, auth()->id());
    }

    public function test_foreign_asn_cannot_be_mistaken_for_a_completed_demo(): void
    {
        User::factory()->supervisor()->create();
        $customer = Customer::create(['kode' => 'REAL', 'nama' => 'Pelanggan Lama']);
        InboundOrder::create(['customer_id' => $customer->id, 'tanggal' => today(), 'asn_no' => RoomMapDemoSeeder::ASN]);
        $before = $this->snapshot();
        try {
            app(RoomMapDemoSeeder::class)->run();
            $this->fail('Foreign order must not be treated as our demo.');
        } catch (RuntimeException $exception) {
            $this->assertStringContainsString('pelanggan lain', $exception->getMessage());
        }
        $this->assertSame($before, $this->snapshot());
    }
}
