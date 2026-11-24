<?php

namespace Tests\Feature;

use App\CageAssetKondisi;
use App\CageStatus;
use App\Filament\Pages\InboundWork;
use App\Filament\Pages\Penimbangan;
use App\Filament\Resources\CageAssetResource\Pages\CreateCageAsset;
use App\Filament\Resources\CageAssetResource\Pages\ListCageAssets;
use App\Models\ActivityLog;
use App\Models\Cage;
use App\Models\CageAsset;
use App\Models\Customer;
use App\Models\InboundOrder;
use App\Models\Location;
use App\Models\PalletType;
use App\Models\Product;
use App\Models\User;
use App\Services\CageLookupService;
use App\Services\CreateInboundCage;
use App\Services\InboundIntakeService;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\TestCase;

class CageAssetOwnershipTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private Customer $owner;

    private Customer $other;

    private Product $product;

    private Product $otherProduct;

    private PalletType $pallet;

    private Location $location;

    private int $sequence = 0;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->actingAs($this->admin = User::factory()->admin()->create());
        $this->owner = Customer::create(['kode' => 'MNP', 'nama' => 'PT Pemilik Palet']);
        $this->other = Customer::create(['kode' => 'OTHER', 'nama' => 'PT Customer Lain']);
        $this->product = Product::create(['customer_id' => $this->owner->id, 'kode' => 'MNP-SKU', 'deskripsi' => 'Barang MNP', 'uom' => 'dus']);
        $this->otherProduct = Product::create(['customer_id' => $this->other->id, 'kode' => 'OTHER-SKU', 'deskripsi' => 'Barang lain', 'uom' => 'dus']);
        $this->pallet = PalletType::create(['nama' => 'Palet Kent', 'letter_prefix' => 'A', 'asset_code_prefix' => 'C', 'tare_kg' => 20]);
        $this->location = Location::create(['kode' => '1-01-01', 'chamber' => '1', 'baris' => '01', 'kolom' => 1, 'kapasitas' => 10]);
    }

    private function asset(bool $owned = true): CageAsset
    {
        $code = 'MNP-'.str_pad((string) ++$this->sequence, 4, '0', STR_PAD_LEFT);

        return CageAsset::create(['kode' => $code, 'barcode' => 'BAR-'.$code, 'pallet_type_id' => $this->pallet->id,
            'owner_customer_id' => $owned ? $this->owner->id : null]);
    }

    private function data(CageAsset $asset, bool $other = false): array
    {
        return ['customer_id' => $other ? $this->other->id : $this->owner->id,
            'product_id' => $other ? $this->otherProduct->id : $this->product->id,
            'cage_asset_kode' => $asset->barcode, 'gross_kg' => 120, 'tare_kg' => 20, 'jumlah_dus' => 10, 'lot_no' => 'LOT-OWNER',
            'planned_location_id' => $this->location->id];
    }

    private function intake(CageAsset $asset, bool $other = false): Cage
    {
        return app(InboundIntakeService::class)->store(null, $this->data($asset, $other), $this->admin, (string) Str::uuid());
    }

    public function test_kent_assets_remain_available_for_any_customer_and_mass_generation_is_kent_owned(): void
    {
        $first = $this->intake($this->asset(false));
        $second = $this->intake($this->asset(false), true);
        $this->assertSame($this->owner->id, $first->customer_id);
        $this->assertSame($this->other->id, $second->customer_id);
        Livewire::test(ListCageAssets::class)->callAction('generateMassal', data: ['pallet_type_id' => $this->pallet->id, 'jumlah' => 2])->assertHasNoActionErrors();
        $this->assertSame(4, CageAsset::whereNull('owner_customer_id')->count());
        $this->assertSame('Kent', $first->cageAsset->ownerLabel());
    }

    public function test_customer_owned_asset_accepts_only_its_owner_and_retains_tare_and_fixed_barcode(): void
    {
        $asset = $this->asset();
        $cage = $this->intake($asset);
        $this->assertSame($asset->id, $cage->cage_asset_id);
        $this->assertSame($asset->barcode, $cage->barcode);
        $this->assertSame('20.00', $cage->tare_kg);
        $this->assertSame('100.00', $cage->net_kg);
        $this->assertSame($asset->id, app(CageLookupService::class)->resolveActiveCage($asset->barcode)->cage_asset_id);
        $this->assertSame($this->owner->nama, $asset->ownerLabel());
    }

    public function test_wrong_customer_intake_rolls_back_order_stock_audit_and_reservation(): void
    {
        $asset = $this->asset();
        try {
            $this->intake($asset, true);
            $this->fail('Customer-owned asset accepted another customer');
        } catch (ValidationException $error) {
            $this->assertArrayHasKey('cage_asset_kode', $error->errors());
            $this->assertStringContainsString($this->owner->nama, $error->getMessage());
        }
        foreach (['cages', 'inbound_orders', 'stock_movements', 'activity_logs'] as $table) {
            $this->assertDatabaseCount($table, 0);
        }
        $this->assertSame($this->owner->id, $asset->fresh()->owner_customer_id);
    }

    public function test_service_rechecks_owner_after_scan_and_before_cage_creation(): void
    {
        $asset = $this->asset(false);
        $lookup = app(CageLookupService::class);
        $this->assertNull($lookup->canBeFilled($asset, $this->other->id));
        $asset->update(['owner_customer_id' => $this->owner->id]);
        $order = InboundOrder::create(['customer_id' => $this->other->id, 'tanggal' => today()]);
        try {
            app(CreateInboundCage::class)->handle($order, $this->data($asset, true));
            $this->fail('Changed owner accepted during intake');
        } catch (ValidationException $error) {
            $this->assertArrayHasKey('cage_asset_kode', $error->errors());
        }
        $this->assertDatabaseCount('cages', 0);
        $this->assertDatabaseCount('stock_movements', 0);
    }

    public function test_inbound_work_and_legacy_weighing_show_wrong_owner_validation(): void
    {
        $asset = $this->asset();
        Livewire::test(InboundWork::class)->fillForm($this->data($asset, true))->call('save')
            ->assertHasFormErrors(['cage_asset_kode']);
        $order = InboundOrder::create(['customer_id' => $this->other->id, 'tanggal' => today()]);
        Livewire::test(Penimbangan::class)->fillForm($this->data($asset, true) + ['inbound_id' => $order->id])->call('create')
            ->assertHasFormErrors(['cage_asset_kode']);
        $this->assertDatabaseCount('cages', 0);
    }

    public function test_customer_owned_asset_can_be_reused_by_owner_after_out_but_not_another_customer(): void
    {
        $asset = $this->asset();
        $first = $this->intake($asset);
        $first->update(['status' => CageStatus::OUT]);
        try {
            $this->intake($asset, true);
            $this->fail('Owner restriction disappeared after OUT');
        } catch (ValidationException $error) {
            $this->assertArrayHasKey('cage_asset_kode', $error->errors());
        }
        $second = $this->intake($asset);
        $this->assertNotSame($first->id, $second->id);
        $this->assertSame($first->cage_asset_id, $second->cage_asset_id);
        $this->assertDatabaseCount('cages', 2);
    }

    public function test_owner_cannot_change_while_contents_are_pending_stored_partial_or_picked(): void
    {
        $asset = $this->asset();
        $cage = $this->intake($asset);
        foreach ([CageStatus::PENDING, CageStatus::STORED, CageStatus::PARTIAL, CageStatus::PICKED] as $status) {
            $cage->update(['status' => $status]);
            try {
                $asset->fresh()->update(['owner_customer_id' => null]);
                $this->fail('Owner changed while active: '.$status->value);
            } catch (ValidationException $error) {
                $this->assertArrayHasKey('owner_customer_id', $error->errors());
            }
            $this->assertSame($this->owner->id, $asset->fresh()->owner_customer_id);
        }
    }

    public function test_empty_asset_owner_changes_are_audited_without_rewriting_old_cycles(): void
    {
        $asset = $this->asset();
        $cage = $this->intake($asset);
        $cage->update(['status' => CageStatus::OUT]);
        $before = $cage->fresh()->getRawOriginal();
        $asset->fresh()->update(['owner_customer_id' => $this->other->id]);
        $log = ActivityLog::where('aksi', 'cage_asset.owner')->sole();
        $this->assertSame($this->owner->id, $log->metadata['before_customer_id']);
        $this->assertSame($this->other->id, $log->metadata['after_customer_id']);
        $this->assertSame($this->admin->id, $log->user_id);
        $this->assertSame($before, $cage->fresh()->getRawOriginal());
    }

    public function test_stale_owner_model_cannot_undo_another_ownership_change(): void
    {
        $asset = $this->asset();
        $stale = $asset->fresh();
        $asset->update(['owner_customer_id' => null]);
        try {
            $stale->update(['owner_customer_id' => $this->other->id]);
            $this->fail('Stale owner change accepted');
        } catch (ValidationException $error) {
            $this->assertArrayHasKey('owner_customer_id', $error->errors());
        }
        $this->assertNull($asset->fresh()->owner_customer_id);
    }

    public function test_model_guard_rejects_reassigning_contents_to_another_customer_or_asset(): void
    {
        $owned = $this->asset();
        $cage = $this->intake($owned);
        try {
            $cage->update(['customer_id' => $this->other->id]);
            $this->fail('Customer changed past ownership guard');
        } catch (ValidationException $error) {
            $this->assertArrayHasKey('cage_asset_id', $error->errors());
        }
        $kentCage = $this->intake($this->asset(false), true);
        try {
            $kentCage->update(['cage_asset_id' => $owned->id]);
            $this->fail('Asset changed past ownership guard');
        } catch (ValidationException $error) {
            $this->assertArrayHasKey('cage_asset_id', $error->errors());
        }
        $this->assertSame($this->owner->id, $cage->fresh()->customer_id);
        $this->assertNotSame($owned->id, $kentCage->fresh()->cage_asset_id);
    }

    public function test_customer_registration_keeps_fixed_tags_without_requiring_a_kent_prefix(): void
    {
        $pallet = PalletType::create(['nama' => 'Palet customer', 'tare_kg' => 14]);
        Livewire::test(ListCageAssets::class)->callAction('create', data: ['owner_customer_id' => $this->owner->id,
            'pallet_type_id' => $pallet->id, 'kode' => 'MNP-0198', 'barcode' => 'SCAN-MNP-0198', 'kondisi' => 'baik'])->assertHasNoActionErrors();
        $asset = CageAsset::where('kode', 'MNP-0198')->sole();
        $this->assertSame('SCAN-MNP-0198', $asset->barcode);
        $this->assertSame($this->owner->id, $asset->owner_customer_id);
        $this->assertSame('14.00', $asset->palletType->tare_kg);
        Livewire::test(CreateCageAsset::class)->fillForm(['owner_customer_id' => $this->owner->id,
            'pallet_type_id' => $pallet->id, 'kode' => 'MNP-0199', 'barcode' => null, 'kondisi' => 'baik'])->call('create')->assertHasNoFormErrors();
        $this->assertSame('MNP-0199', CageAsset::where('kode', 'MNP-0199')->sole()->barcode);
    }

    public function test_master_table_shows_owner_and_filters_kent_or_specific_customers(): void
    {
        $owned = $this->asset();
        $kent = $this->asset(false);
        Livewire::test(ListCageAssets::class)->assertCanSeeTableRecords([$owned, $kent])->assertSee($this->owner->nama)
            ->filterTable('customer_owned', true)->assertCanSeeTableRecords([$owned])->assertCanNotSeeTableRecords([$kent])
            ->resetTableFilters()->filterTable('customer_owned', false)->assertCanSeeTableRecords([$kent])->assertCanNotSeeTableRecords([$owned])
            ->resetTableFilters()->filterTable('owner_customer_id', $this->owner->id)->assertCanSeeTableRecords([$owned])->assertCanNotSeeTableRecords([$kent]);
    }

    public function test_master_edit_updates_empty_ownership_and_keeps_occupied_ownership_locked(): void
    {
        $asset = $this->asset(false);
        Livewire::test(ListCageAssets::class)->callTableAction('edit', $asset, data: ['owner_customer_id' => $this->owner->id, 'kondisi' => 'baik'])
            ->assertHasNoTableActionErrors();
        $this->assertSame($this->owner->id, $asset->fresh()->owner_customer_id);
        Livewire::test(ListCageAssets::class)->callTableAction('edit', $asset->fresh(), data: ['owner_customer_id' => null, 'kondisi' => 'baik'])
            ->assertHasNoTableActionErrors();
        $this->assertNull($asset->fresh()->owner_customer_id);
        $asset = $this->asset();
        $this->intake($asset);
        Livewire::test(ListCageAssets::class)->callTableAction('edit', $asset->fresh(), data: ['owner_customer_id' => $this->other->id, 'kondisi' => 'baik'])
            ->assertHasNoTableActionErrors();
        $this->assertSame($this->owner->id, $asset->fresh()->owner_customer_id);
    }

    public function test_fixed_tag_cannot_collide_with_another_assets_code_or_barcode(): void
    {
        $existing = $this->asset();
        foreach ([['kode' => $existing->barcode, 'barcode' => 'UNIQUE-A'], ['kode' => 'UNIQUE-B', 'barcode' => $existing->kode]] as $tags) {
            try {
                CageAsset::create($tags + ['pallet_type_id' => $this->pallet->id, 'owner_customer_id' => $this->owner->id]);
                $this->fail('Ambiguous scan identity accepted');
            } catch (ValidationException $error) {
                $this->assertNotEmpty($error->errors());
            }
        }
        $this->assertDatabaseCount('cage_assets', 1);
        $this->intake($existing);
        try {
            $existing->update(['barcode' => 'CHANGED']);
            $this->fail('Used fixed barcode changed');
        } catch (ValidationException $error) {
            $this->assertArrayHasKey('kode', $error->errors());
        }
        $this->assertSame($existing->kode, $existing->fresh()->kode);
        $this->assertSame('BAR-'.$existing->kode, $existing->fresh()->barcode);
    }

    public function test_master_form_rejects_missing_and_ambiguous_customer_tags_at_the_correct_field(): void
    {
        $existing = $this->asset();
        Livewire::test(CreateCageAsset::class)->fillForm(['owner_customer_id' => $this->owner->id,
            'pallet_type_id' => $this->pallet->id, 'kode' => null, 'kondisi' => 'baik'])->call('create')->assertHasFormErrors(['kode']);
        Livewire::test(ListCageAssets::class)->callAction('create', data: ['owner_customer_id' => $this->owner->id,
            'pallet_type_id' => $this->pallet->id, 'kode' => $existing->barcode, 'kondisi' => 'baik'])->assertHasActionErrors(['kode']);
        Livewire::test(ListCageAssets::class)->callAction('create', data: ['owner_customer_id' => $this->owner->id,
            'pallet_type_id' => $this->pallet->id, 'kode' => 'MNP-NEW', 'barcode' => $existing->kode, 'kondisi' => 'baik'])->assertHasActionErrors(['barcode']);
        $this->assertDatabaseCount('cage_assets', 1);
    }

    public function test_existing_condition_and_occupied_asset_restrictions_still_apply_to_owner(): void
    {
        $asset = $this->asset();
        $asset->update(['kondisi' => CageAssetKondisi::RUSAK]);
        $this->assertStringContainsString('Rusak', app(CageLookupService::class)->canBeFilled($asset, $this->owner->id));
        $asset->update(['kondisi' => CageAssetKondisi::BAIK]);
        $this->intake($asset);
        $this->assertStringContainsString('terisi', app(CageLookupService::class)->canBeFilled($asset->fresh(), $this->owner->id));
    }

    public function test_owner_customer_cannot_be_deleted_and_unknown_owner_is_rejected(): void
    {
        $this->asset();
        try {
            CageAsset::create(['kode' => 'BAD', 'barcode' => 'BAD', 'pallet_type_id' => $this->pallet->id, 'owner_customer_id' => 999999]);
            $this->fail('Unknown owner accepted');
        } catch (ValidationException $error) {
            $this->assertArrayHasKey('owner_customer_id', $error->errors());
        }
        $this->expectException(QueryException::class);
        $this->owner->delete();
    }
}
