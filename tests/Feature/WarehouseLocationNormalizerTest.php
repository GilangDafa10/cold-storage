<?php

namespace Tests\Feature;

use App\Models\Location;
use App\Models\Setting;
use App\Services\WarehouseLocationNormalizer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class WarehouseLocationNormalizerTest extends TestCase
{
    use RefreshDatabase;

    public function test_normalization_preserves_numbered_points_ids_and_every_old_barcode_and_is_repeatable(): void
    {
        $fixed = Location::create(['kode' => '1-01-01', 'chamber' => '1', 'baris' => '01', 'kolom' => 1, 'kapasitas' => 3, 'status' => 'normal']);
        $old = Location::create(['kode' => 'A-L1', 'chamber' => 'A', 'baris' => null, 'kolom' => null, 'kapasitas' => 1, 'status' => 'normal']);
        $demo = Location::create(['kode' => 'DMO1-01-01', 'chamber' => 'DMO1', 'baris' => '01', 'kolom' => 1, 'kapasitas' => 3, 'status' => 'blocked']);
        $normalizer = app(WarehouseLocationNormalizer::class);
        $this->assertCount(2, $normalizer->run());
        $this->assertSame('A-L1', $old->fresh()->kode);
        $this->assertSame(8, $fixed->fresh()->kapasitas);
        $this->assertCount(2, $normalizer->run(true));
        $this->assertSame('1-01-01', $fixed->fresh()->kode);
        $this->assertSame('1-01-02', $old->fresh()->kode);
        $this->assertSame('1-02-01', $demo->fresh()->kode);
        $this->assertSame('blocked', $demo->fresh()->status);
        foreach ([$fixed, $old, $demo] as $location) {
            $this->assertSame($location->id, Location::findByBarcode($location->kode)->id);
            $this->assertSame(8, $location->fresh()->kapasitas);
        }
        $this->assertCount(0, $normalizer->run(true));
        $this->assertSame(3, Location::count());
    }

    public function test_unknown_room_or_ambiguous_alias_rolls_back_the_entire_batch(): void
    {
        $fixed = Location::create(['kode' => '1-01-01', 'chamber' => '1', 'baris' => '01', 'kolom' => 1, 'kapasitas' => 3]);
        $old = Location::create(['kode' => 'A-L1', 'legacy_kode' => 'VERY-OLD', 'chamber' => 'A', 'kapasitas' => 1]);
        try {
            app(WarehouseLocationNormalizer::class)->run(true);
            $this->fail('Multiple aliases must not be overwritten');
        } catch (ValidationException) {
            $this->assertSame(8, $fixed->fresh()->kapasitas);
            $this->assertSame('VERY-OLD', $old->fresh()->legacy_kode);
        }
    }

    public function test_normalizer_preserves_warehouse_stack_height_and_cli_defaults_to_preview(): void
    {
        Setting::current()->update(['max_stack_height' => 9]);
        $point = Location::create(['kode' => '2-01-01', 'chamber' => '2', 'baris' => '01', 'kolom' => 1, 'kapasitas' => 12]);
        $this->assertCount(0, app(WarehouseLocationNormalizer::class)->run(true));
        $this->assertSame(9, $point->fresh()->kapasitas);
        $old = Location::create(['kode' => 'B-L1', 'chamber' => 'B', 'kapasitas' => 1]);
        $this->artisan('locations:normalize-warehouse')->assertSuccessful();
        $this->assertSame('B-L1', $old->fresh()->kode);
        $this->artisan('locations:normalize-warehouse', ['--apply' => true, '--capacity' => 12])->assertSuccessful();
        $this->assertSame(9, $old->fresh()->kapasitas);
    }
}
