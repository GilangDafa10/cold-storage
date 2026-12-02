<?php

namespace Tests\Feature;

use App\Filament\Pages\InboundWork;
use App\Models\ActivityLog;
use App\Models\Cage;
use App\Models\CageAsset;
use App\Models\Customer;
use App\Models\Location;
use App\Models\PalletType;
use App\Models\Product;
use App\Models\Setting;
use App\Models\User;
use App\Services\InboundIntakeService;
use App\Services\TareCalculatorService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\TestCase;

class InboundManualTareWorkflowTest extends TestCase
{
    use RefreshDatabase;

    private CageAsset $asset;

    private array $data;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->admin = User::factory()->admin()->create();
        $this->actingAs($this->admin);
        $c = Customer::create(['kode' => 'TARE-QA', 'nama' => 'Tare QA']);
        $p = Product::create(['customer_id' => $c->id, 'kode' => 'SKU-TARE', 'deskripsi' => 'Uji tare', 'uom' => 'dus']);
        $t = PalletType::create(['nama' => 'Cage besi QA', 'asset_code_prefix' => 'C', 'tare_kg' => 147, 'tare_min_kg' => 140, 'tare_max_kg' => 170]);
        $this->asset = CageAsset::create(['kode' => 'QA-TARE-1', 'barcode' => 'QA-TARE-1', 'pallet_type_id' => $t->id]);
        $l = Location::create(['chamber' => '4', 'block' => 'A', 'lane' => 1, 'depth' => 1, 'kapasitas' => 3]);
        $this->data = ['customer_id' => $c->id, 'product_id' => $p->id, 'cage_asset_kode' => $this->asset->kode, 'planned_location_id' => $l->id, 'gross_kg' => 247, 'jumlah_dus' => 10, 'lot_no' => 'TARE-QA'];
    }

    private function receive(array $extra = []): Cage
    {
        return app(InboundIntakeService::class)->store(null, $extra + $this->data, $this->admin, (string) Str::uuid());
    }

    public function test_manual_default_blank_blocks_missing_tare_without_writing_stock(): void
    {
        $this->assertFalse(Setting::autoFillTare());
        Livewire::test(InboundWork::class)->fillForm($this->data)->assertFormSet(['tare_kg' => null])->call('save')->assertHasFormErrors(['tare_kg']);
        try {
            $this->receive();
            $this->fail('Missing tare accepted');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('tare_kg', $e->errors());
        }
        $this->assertDatabaseCount('cages', 0);
        $this->assertDatabaseCount('stock_movements', 0);
        $this->assertNull($this->asset->fresh()->individual_tare_kg);
    }

    public function test_first_measurement_sets_master_once_and_audits_operator(): void
    {
        $c = $this->receive(['tare_kg' => 147]);
        $this->assertSame('100.00', $c->net_kg);
        $this->assertSame('147.00', $this->asset->fresh()->individual_tare_kg);
        $this->assertDatabaseHas('activity_logs', ['aksi' => 'cage_asset.tare', 'record_id' => $this->asset->id, 'user_id' => $this->admin->id]);
        $c->update(['status' => 'OUT']);
        $next = $this->receive(['tare_kg' => 174, 'gross_kg' => 274]);
        $this->assertSame('100.00', $next->net_kg);
        $this->assertSame('174.00', $next->tare_kg);
        $this->assertSame('147.00', $this->asset->fresh()->individual_tare_kg);
        $this->assertSame(1, ActivityLog::where('aksi', 'cage_asset.tare')->count());
        $this->assertDatabaseCount('stock_movements', 2);
    }

    public function test_warning_threshold_and_range_are_advisory_and_visible(): void
    {
        $this->actingAs(User::factory()->supervisor()->create());
        $this->asset->update(['individual_tare_kg' => 147]);
        $this->actingAs($this->admin);
        $s = app(TareCalculatorService::class);
        $this->assertSame([], $s->warnings($this->asset, $this->asset->palletType, 150));
        $this->assertCount(1, $s->warnings($this->asset, $this->asset->palletType, 150.01));
        $this->assertCount(2, $s->warnings($this->asset, $this->asset->palletType, 174));
        Livewire::test(InboundWork::class)->fillForm($this->data + ['tare_kg' => 174])->assertSee('Tare cage ini biasanya 147.00 kg, yakin 174.00 kg?')->assertSee('Tare di luar batas wajar')->call('save')->assertHasNoFormErrors()->assertFormSet(['tare_kg' => null]);
        $this->assertSame('73.00', Cage::sole()->net_kg);
        $this->assertSame('147.00', $this->asset->fresh()->individual_tare_kg);
    }

    public function test_auto_setting_prefills_individual_tare_including_zero_and_reset_respects_mode(): void
    {
        $this->actingAs(User::factory()->supervisor()->create());
        $this->asset->update(['individual_tare_kg' => 0]);
        Setting::current()->update(['auto_fill_tare' => true]);
        $this->actingAs($this->admin);
        Livewire::test(InboundWork::class)->fillForm($this->data)->assertFormSet(['tare_kg' => 0])->call('save')->assertHasNoFormErrors();
        $this->assertSame('247.00', Cage::sole()->net_kg);
    }

    public function test_auto_tare_from_scan_remains_editable_and_duplicate_scan_preserves_the_override(): void
    {
        $this->actingAs(User::factory()->supervisor()->create());
        $this->asset->update(['individual_tare_kg' => 161]);
        Setting::current()->update(['auto_fill_tare' => true]);
        $this->actingAs($this->admin);
        $page = Livewire::test(InboundWork::class)
            ->fillForm(collect($this->data)->except(['cage_asset_kode', 'gross_kg'])->all())
            ->call('scanCage', $this->asset->kode)->assertFormSet(['tare_kg' => 161])
            ->set('data.tare_kg', 162)->set('data.gross_kg', 361)
            ->call('scanCage', $this->asset->barcode)->assertFormSet(['tare_kg' => 162, 'gross_kg' => 361]);
        $page->call('save')->assertHasNoFormErrors();
        $this->assertSame('162.00', Cage::sole()->tare_kg);
        $this->assertSame('199.00', Cage::sole()->net_kg);
        $this->assertSame('161.00', $this->asset->fresh()->individual_tare_kg);
    }

    public function test_failed_intake_rolls_back_initial_master_and_audit(): void
    {
        $l = Location::find($this->data['planned_location_id']);
        $l->update(['status' => 'blocked']);
        try {
            $this->receive(['tare_kg' => 147]);
            $this->fail('Blocked location accepted');
        } catch (ValidationException $e) {
        }
        $this->assertNull($this->asset->fresh()->individual_tare_kg);
        $this->assertSame(0, ActivityLog::where('aksi', 'cage_asset.tare')->count());
        $this->assertDatabaseCount('cages', 0);
        $this->assertDatabaseCount('stock_movements', 0);
    }

    public function test_repeated_submission_has_one_initial_measurement_and_one_movement(): void
    {
        $token = (string) Str::uuid();
        $s = app(InboundIntakeService::class);
        $a = $s->store(null, $this->data + ['tare_kg' => 147], $this->admin, $token);
        $b = $s->store(null, $this->data + ['tare_kg' => 147], $this->admin, $token);
        $this->assertSame($a->id, $b->id);
        $this->assertDatabaseCount('stock_movements', 1);
        $this->assertSame(1, ActivityLog::where('aksi', 'cage_asset.tare')->count());
    }

    public function test_tare_range_rejects_reversed_bounds_and_accepts_open_bounds(): void
    {
        try {
            $this->asset->palletType->update(['tare_min_kg' => 170, 'tare_max_kg' => 140]);
            $this->fail('Reversed bounds saved');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('tare_max_kg', $e->errors());
        }
        $this->asset->palletType->refresh()->update(['tare_min_kg' => null, 'tare_max_kg' => 150]);
        $this->assertCount(1, app(TareCalculatorService::class)->warnings(null, $this->asset->palletType, 160));
    }

    public function test_batch_preparation_is_idempotent_and_leaves_existing_assets_alone(): void
    {
        $before = $this->asset->fresh()->getAttributes();
        $count = PalletType::count();
        $this->artisan('cold-storage:prepare-cage-batches')->assertSuccessful();
        $this->assertSame($count, PalletType::count());
        $this->artisan('cold-storage:prepare-cage-batches', ['--apply' => true])->assertSuccessful();
        $this->artisan('cold-storage:prepare-cage-batches', ['--apply' => true])->assertSuccessful();
        $this->assertSame($count + 2, PalletType::count());
        $this->assertSame($before, $this->asset->fresh()->getAttributes());
        $this->assertSame('161.00',PalletType::where('kode','CG-B2')->sole()->tare_kg);
        $this->assertSame(2,ActivityLog::where('aksi','pallet_type.buat_batch')->count());
    }
}
