<?php

namespace Tests\Feature;

use App\Models\Cage;
use App\Models\CageAsset;
use App\Models\Customer;
use App\Models\InboundOrder;
use App\Models\Location;
use App\Models\PalletType;
use App\Models\Product;
use App\Models\Setting;
use App\Models\User;
use Database\Seeders\AlignSimulationLocationsToRoomPlanSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Tests\TestCase;

class AlignSimulationLocationsToRoomPlanTest extends TestCase
{
    use RefreshDatabase;

    private function fixture(): array
    {
        $actor = User::factory()->supervisor()->create();
        $customer = Customer::create(['kode' => 'ALIGN', 'nama' => 'Simulasi']);
        $product = Product::create(['customer_id' => $customer->id, 'kode' => 'ALIGN', 'deskripsi' => 'Barang simulasi', 'uom' => 'dus']);
        $pallet = PalletType::create(['nama' => 'Simulasi', 'tare_kg' => 10]);
        $order = InboundOrder::create(['customer_id' => $customer->id, 'tanggal' => today()]);
        $source = Location::create(['chamber' => '3', 'block' => 'A', 'lane' => 1, 'depth' => 1, 'kapasitas' => 4, 'status' => 'normal', 'assigned_customer_id' => $customer->id]);
        $destination = Location::create(['chamber' => '1', 'block' => 'B', 'lane' => 1, 'depth' => 1, 'kapasitas' => 2, 'status' => 'normal']);
        $cages = [];
        foreach (['STORED', 'PENDING', 'STORED'] as $i => $status) {
            $asset = CageAsset::create(['kode' => 'ALIGN-'.$i, 'barcode' => 'ALIGN-'.$i, 'pallet_type_id' => $pallet->id]);
            $cages[] = Cage::create(['cage_asset_id' => $asset->id, 'inbound_id' => $order->id, 'customer_id' => $customer->id,
                'product_id' => $product->id, 'pallet_type_id' => $pallet->id, 'status' => $status,
                'tgl_masuk' => '2026-09-17', 'lot_no' => 'ALIGN-'.$i, 'gross_kg' => 110, 'tare_kg' => 10, 'net_kg' => 100,
                'jumlah_dus_awal' => 10, 'jumlah_dus_sisa' => 10,
                'location_id' => $i === 0 ? $source->id : null, 'stack_position' => $i === 0 ? 1 : null,
                'planned_location_id' => $i === 1 ? $source->id : null, 'planned_location_code' => $i === 1 ? $source->kode : null]);
        }
        $plan = ['actor_id' => $actor->id, 'changes' => [['id' => $source->id, 'before' => $source->fresh()->getRawOriginal(),
            'after' => ['chamber' => '1', 'block' => 'C', 'lane' => 1, 'depth' => 1, 'location_type' => 'floor']]],
            'orphan_before' => $cages[2]->fresh()->getRawOriginal(), 'destination_id' => $destination->id];

        return [$plan, $source, $destination, $cages, $product];
    }

    private function snapshot(): array
    {
        return collect(['locations', 'cages', 'stock_movements', 'cage_location_movements', 'activity_logs'])
            ->mapWithKeys(fn ($table) => [$table => DB::table($table)->orderBy('id')->get()->toJson()])->all();
    }

    public function test_repair_preserves_ids_balances_aliases_and_history_and_can_be_reapplied(): void
    {
        [$plan, $source, $destination, $cages] = $this->fixture();
        $before = $this->snapshot();
        app(AlignSimulationLocationsToRoomPlanSeeder::class)->run($plan);
        $this->assertSame('1-C01', $source->fresh()->kode);
        $this->assertSame('3-A01', $source->fresh()->legacy_kode);
        $this->assertSame(8, $source->fresh()->kapasitas);
        $this->assertSame($source->id, $cages[0]->fresh()->location_id);
        $this->assertSame($source->id, $cages[1]->fresh()->planned_location_id);
        $this->assertSame('1-C01', $cages[1]->fresh()->planned_location_code);
        $this->assertSame(2, $cages[1]->fresh()->label_revision);
        $this->assertSame($destination->id, $cages[2]->fresh()->location_id);
        $this->assertSame(1, $cages[2]->fresh()->stack_position);
        $this->assertSame(Arr::except($plan['orphan_before'], ['location_id', 'stack_position', 'updated_at']),
            Arr::except($cages[2]->fresh()->getRawOriginal(), ['location_id', 'stack_position', 'updated_at']));
        foreach (['stock_movements', 'cage_location_movements'] as $table) {
            $this->assertSame($before[$table], $this->snapshot()[$table]);
        }
        $this->assertDatabaseCount('activity_logs', 2);
        $this->assertDatabaseHas('activity_logs', ['aksi' => 'cage.update', 'record_id' => $cages[2]->id, 'user_id' => $plan['actor_id']]);
        $after = $this->snapshot();
        app(AlignSimulationLocationsToRoomPlanSeeder::class)->run($plan);
        $this->assertSame($after, $this->snapshot());
    }

    public function test_stale_snapshot_aborts_the_entire_batch(): void
    {
        [$plan, $source] = $this->fixture();
        $source->update(['status' => 'blocked']);
        $before = $this->snapshot();
        try {
            app(AlignSimulationLocationsToRoomPlanSeeder::class)->run($plan);
            $this->fail('Stale plans must be rejected');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('berubah', $e->getMessage());
        }
        $this->assertSame($before, $this->snapshot());
    }

    public function test_code_collision_and_occupied_lanes_abort_without_partial_updates(): void
    {
        [$plan] = $this->fixture();
        Location::create(['chamber' => '1', 'block' => 'C', 'lane' => 1, 'depth' => 2, 'kapasitas' => 2]);
        $before = $this->snapshot();
        try {
            app(AlignSimulationLocationsToRoomPlanSeeder::class)->run($plan);
            $this->fail('Existing lane must not be merged');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('sudah digunakan', $e->getMessage());
        }
        $this->assertSame($before, $this->snapshot());
    }

    public function test_blocked_orphan_destination_rolls_back_location_mapping_too(): void
    {
        [$plan, , $destination] = $this->fixture();
        $destination->update(['status' => 'blocked']);
        $before = $this->snapshot();
        try {
            app(AlignSimulationLocationsToRoomPlanSeeder::class)->run($plan);
            $this->fail('Blocked destination must be rejected');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('Tujuan rekonsiliasi', $e->getMessage());
        }
        $this->assertSame($before, $this->snapshot());
    }

    public function test_zone_mismatch_rolls_back_all_changes(): void
    {
        [$plan] = $this->fixture();
        Setting::firstOrCreate(['id' => 1])->update(['room_storage_rules' => [['chamber' => '1', 'halal_policy' => 'halal', 'categories' => []]]]);
        $before = $this->snapshot();
        try {
            app(AlignSimulationLocationsToRoomPlanSeeder::class)->run($plan);
            $this->fail('Unclassified cargo must not enter a halal room');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('Zona tujuan', $e->getMessage());
        }
        $this->assertSame($before, $this->snapshot());
    }

    public function test_seeder_requires_an_explicit_reviewed_plan(): void
    {
        $this->expectException(RuntimeException::class);
        app(AlignSimulationLocationsToRoomPlanSeeder::class)->run();
    }
}
