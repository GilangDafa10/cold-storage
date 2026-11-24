<?php

namespace Tests\Feature;

use App\Filament\Pages\InboundWork;
use App\Filament\Resources\CageAssetResource\Pages\CreateCageAsset;
use App\Filament\Resources\CageAssetResource\Pages\ListCageAssets;
use App\Filament\Resources\PalletTypeResource\Pages\CreatePalletType;
use App\Models\CageAsset;
use App\Models\Customer;
use App\Models\Location;
use App\Models\PalletType;
use App\Models\Product;
use App\Models\User;
use App\Services\CageAssetIdGenerator;
use App\Services\InboundIntakeService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\TestCase;

class AssetCodeFormatTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->actingAs(User::factory()->supervisor()->create());
    }

    private function type(string $prefix = 'C', string $name = 'Cage besi'): PalletType
    {
        return PalletType::create(['nama' => $name, 'asset_code_prefix' => $prefix, 'tare_kg' => 20]);
    }

    public function test_sequences_are_shared_by_asset_kind_and_untagged_pallet_uses_the_same_p_sequence(): void
    {
        $g = app(CageAssetIdGenerator::class);
        $a = $this->type();
        $b = $this->type('C', 'Cage ukuran kedua');
        $p = $this->type('P', 'Palet plastik');
        $this->assertSame(['C00001', 'C00002'], $g->generateBatch($a, 2)->pluck('kode')->all());
        $this->assertSame('C00003', $g->generateBatch($b, 1)->sole()->kode);
        $this->assertSame('P00001', $g->generateBatch($p, 1)->sole()->kode);
        $untagged = $g->generateUntaggedPallet($p);
        $this->assertSame('P00002', $untagged->kode);
        $this->assertNull($untagged->owner_customer_id);
        $this->assertSame('P00003', $g->generate($p));
    }

    public function test_fixed_codes_and_barcodes_are_skipped_and_deleted_codes_are_not_reused(): void
    {
        $p = $this->type();
        CageAsset::create(['kode' => 'C00001', 'barcode' => 'FIXED-1', 'pallet_type_id' => $p->id]);
        CageAsset::create(['kode' => 'FIXED-2', 'barcode' => 'C00002', 'pallet_type_id' => $p->id]);
        $g = app(CageAssetIdGenerator::class);
        $asset = $g->generateBatch($p, 1)->sole();
        $this->assertSame('C00003', $asset->kode);
        $asset->delete();
        $this->assertSame('C00004', $g->generateBatch($p, 1)->sole()->kode);
    }

    public function test_untagged_pallet_cannot_use_a_cage_type_or_an_unconfigured_legacy_type(): void
    {
        foreach ([$this->type(), PalletType::create(['nama' => 'Jenis belum dipilih', 'letter_prefix' => 'P', 'tare_kg' => 20])] as $type) {
            try {
                app(CageAssetIdGenerator::class)->generateUntaggedPallet($type);
                $this->fail('Cage or unconfigured legacy type received a plastic pallet code');
            } catch (ValidationException $error) {
                $this->assertArrayHasKey('untagged_pallet_type_id', $error->errors());
            }
        }
        $this->assertDatabaseCount('cage_assets', 0);
    }

    public function test_exhausted_batch_rolls_back_without_partial_assets_or_advancing_counter(): void
    {
        $p = $this->type();
        DB::table('asset_number_sequences')->where('prefix', 'C')->update(['last_number' => 99998]);
        try {
            app(CageAssetIdGenerator::class)->generateBatch($p, 2);
            $this->fail('Exhausted sequence created partial batch');
        } catch (ValidationException $error) {
            $this->assertStringContainsString('C99999', $error->getMessage());
        }
        $this->assertDatabaseCount('cage_assets', 0);
        $this->assertSame(99998, (int) DB::table('asset_number_sequences')->where('prefix', 'C')->value('last_number'));
        $this->assertSame('C99999', app(CageAssetIdGenerator::class)->generateBatch($p, 1)->sole()->kode);
    }

    public function test_single_create_and_batch_forms_share_numbering_and_default_to_kent(): void
    {
        $p = $this->type();
        Livewire::test(CreateCageAsset::class)->fillForm(['pallet_type_id' => $p->id])->call('create')->assertHasNoFormErrors();
        $asset = CageAsset::sole();
        $notification = collect(session('filament.notifications'))->last();
        $this->assertSame('Cage Asset C00001 berhasil dibuat', $notification['title']);
        $this->assertSame(route('cage-assets.label', $asset), $notification['actions'][0]['url']);
        $this->assertTrue($notification['actions'][0]['shouldOpenUrlInNewTab']);
        Livewire::test(ListCageAssets::class)->callAction('generateMassal', data: ['pallet_type_id' => $p->id, 'jumlah' => 2])
            ->assertHasNoActionErrors();
        $this->assertSame(['C00001', 'C00002', 'C00003'], CageAsset::orderBy('id')->pluck('kode')->all());
        $this->assertSame(0, CageAsset::whereNotNull('owner_customer_id')->count());
    }

    public function test_single_create_modal_returns_to_first_page_and_shows_latest_asset_with_its_print_link(): void
    {
        $type = $this->type();
        $older = app(CageAssetIdGenerator::class)->generateBatch($type, 12);
        $page = Livewire::test(ListCageAssets::class)->set('tableRecordsPerPage', 10)->call('gotoPage', 2)
            ->callAction('create', data: ['pallet_type_id' => $type->id])->assertHasNoActionErrors();
        $asset = CageAsset::latest('id')->firstOrFail();
        $this->assertSame('C00013', $asset->kode);
        $page->assertCanSeeTableRecords([$asset, $older->last()], inOrder: true)
            ->assertCanNotSeeTableRecords([$older->first()]);
        $notification = collect(session('filament.notifications'))->last();
        $this->assertSame('Cage Asset C00013 berhasil dibuat', $notification['title']);
        $this->assertSame(route('cage-assets.label', $asset), $notification['actions'][0]['url']);
        $this->assertTrue($notification['actions'][0]['shouldOpenUrlInNewTab']);
        $this->assertDatabaseCount('cage_assets', 13);
        $this->assertDatabaseCount('cages', 0);
    }

    public function test_pallet_type_form_accepts_repeated_c_prefixes_and_rejects_other_letters(): void
    {
        $this->type();
        Livewire::test(CreatePalletType::class)->fillForm(['nama' => 'Cage tambahan', 'asset_code_prefix' => 'C', 'tare_kg' => 25])
            ->call('create')->assertHasNoFormErrors();
        $this->assertSame(2, PalletType::where('asset_code_prefix', 'C')->count());
        Livewire::test(CreatePalletType::class)->fillForm(['nama' => 'Salah kode', 'asset_code_prefix' => 'A', 'tare_kg' => 25])
            ->call('create')->assertHasFormErrors(['asset_code_prefix']);
    }

    public function test_unconfigured_legacy_type_needs_explicit_choice_and_existing_tags_remain_unchanged(): void
    {
        $p = PalletType::create(['nama' => 'Jenis lama', 'letter_prefix' => 'A', 'tare_kg' => 20]);
        $legacy = CageAsset::create(['kode' => 'A-0001', 'barcode' => 'P-000001', 'pallet_type_id' => $p->id]);
        try {
            app(CageAssetIdGenerator::class)->generate($p);
            $this->fail('Unknown asset kind was inferred from legacy letter');
        } catch (ValidationException $error) {
            $this->assertArrayHasKey('pallet_type_id', $error->errors());
        }
        $p->update(['asset_code_prefix' => 'C']);
        $this->assertSame('C00001', app(CageAssetIdGenerator::class)->generate($p));
        $this->assertSame('A-0001', $legacy->fresh()->kode);
        $this->assertSame('P-000001', $legacy->fresh()->barcode);
    }

    public function test_migration_seeds_counters_from_existing_codes_and_barcodes_without_renumbering(): void
    {
        $p = $this->type();
        CageAsset::create(['kode' => 'C00013', 'barcode' => 'OLD-CODE', 'pallet_type_id' => $p->id]);
        CageAsset::create(['kode' => 'OLD-PALLET', 'barcode' => 'P00017', 'pallet_type_id' => $p->id]);
        $migration = require database_path('migrations/2026_11_12_114022_add_individual_tare_and_asset_code_sequences.php');
        $migration->down();
        $before = DB::table('cage_assets')->orderBy('id')->get()->map(fn ($row) => (array) $row)->all();
        $migration->up();
        $after = DB::table('cage_assets')->orderBy('id')->get()->map(function ($row) {
            $row = (array) $row;
            unset($row['individual_tare_kg']);

            return $row;
        })->all();
        $this->assertSame($before, $after);
        $this->assertSame(13, (int) DB::table('asset_number_sequences')->where('prefix', 'C')->value('last_number'));
        $this->assertSame(17, (int) DB::table('asset_number_sequences')->where('prefix', 'P')->value('last_number'));
    }

    public function test_untagged_default_is_kent_and_retry_preserves_an_old_customer_default(): void
    {
        $user = auth()->user();
        $customer = Customer::create(['kode' => 'DEFAULT', 'nama' => 'Customer lama']);
        $product = Product::create(['customer_id' => $customer->id, 'kode' => 'SKU', 'deskripsi' => 'Produk', 'uom' => 'dus']);
        $location = Location::create(['kode' => '1-01-01', 'chamber' => '1', 'baris' => '01', 'kolom' => 1, 'kapasitas' => 20]);
        $data = ['customer_id' => $customer->id, 'product_id' => $product->id, 'planned_location_id' => $location->id,
            'untagged_pallet' => true, 'untagged_pallet_type_id' => $this->type('P', 'Plastik')->id,
            'gross_kg' => 120, 'tare_kg' => 20, 'jumlah_dus' => 10, 'lot_no' => 'LOT'];
        $service = app(InboundIntakeService::class);
        $new = $service->store(null, $data, $user, (string) Str::uuid());
        $this->assertNull($new->cageAsset->owner_customer_id);
        $token = (string) Str::uuid();
        $old = $service->store(null, $data + ['untagged_owner' => 'customer'], $user, $token);
        $this->assertSame($old->id, $service->store(null, $data, $user, $token)->id);
        $this->assertSame($customer->id, $old->cageAsset->fresh()->owner_customer_id);
        $this->assertDatabaseCount('cages', 2);
        Livewire::test(InboundWork::class)->assertFormSet(['untagged_owner' => 'kent']);
    }
}
