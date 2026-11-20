<?php

namespace Tests\Feature;

use App\Filament\Resources\CageAssetResource\Pages\ListCageAssets;
use App\Filament\Resources\CustomerResource\Pages\ListCustomers;
use App\Filament\Resources\LocationResource\Pages\ListLocations;
use App\Filament\Resources\PalletTypeResource\Pages\ListPalletTypes;
use App\Filament\Resources\PricingTypeResource\Pages\ListPricingTypes;
use App\Filament\Resources\ProductResource\Pages\ListProducts;
use App\Filament\Resources\RateCardResource\Pages\ListRateCards;
use App\Models\CageAsset;
use App\Models\Customer;
use App\Models\Location;
use App\Models\PalletType;
use App\Models\User;
use Filament\Forms\Components\Select;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class MasterDataPopupTest extends TestCase
{
    use RefreshDatabase;

    public function test_all_master_add_actions_open_centered_forms_without_redirects(): void
    {
        $this->actingAs(User::factory()->supervisor()->create());

        foreach ([ListCustomers::class, ListProducts::class, ListLocations::class, ListCageAssets::class, ListPalletTypes::class, ListPricingTypes::class, ListRateCards::class] as $page) {
            $component = Livewire::test($page);
            $action = $component->instance()->getAction('create');
            $this->assertNull($action->getUrl(), $page);
            $this->assertFalse($action->isModalSlideOver(), $page);
            $component->mountAction('create')->assertActionMounted('create');
            $this->assertNotEmpty($component->instance()->getMountedActionForm()->getComponents());
            $this->assertNull($component->instance()->getTable()->getHeading());
        }
    }

    public function test_customer_popup_saves_and_stays_on_the_list(): void
    {
        $this->actingAs(User::factory()->supervisor()->create());
        Livewire::test(ListCustomers::class)
            ->callAction('create', data: ['master_search' => 'PT Popup', 'kode' => 'POPUP', 'nama' => 'PT Popup'])
            ->assertHasNoActionErrors()->assertNoRedirect();
        $this->assertDatabaseHas('customers', ['kode' => 'POPUP', 'nama' => 'PT Popup']);
    }

    public function test_master_tables_align_descriptions_amounts_and_statuses_by_their_meaning(): void
    {
        $this->actingAs(User::factory()->supervisor()->create());

        foreach ([
            [ListCustomers::class, ['alamat' => 'start', 'pic' => 'start', 'fifo_mode' => 'center', 'latestSpeedReview.suggested_speed' => 'center']],
            [ListProducts::class, ['deskripsi' => 'start', 'kode' => 'center', 'tipe' => 'center', 'berat_per_dus' => 'center', 'uom' => 'center', 'pallet_denomination' => 'center', 'fifo_mode' => 'center']],
            [ListLocations::class, ['storage_zone' => 'center', 'kapasitas' => 'center', 'occupying_cages_count' => 'center', 'occupancy_status' => 'center']],
            [ListCageAssets::class, ['palletType.nama' => 'start', 'kode' => 'center', 'barcode' => 'center', 'individual_tare_kg' => 'center', 'effective_tare' => 'center', 'nomor_lama' => 'center', 'kondisi' => 'center']],
            [ListPalletTypes::class, ['nama' => 'start', 'tare_kg' => 'center', 'created_at' => 'center', 'updated_at' => 'center', 'asset_code_prefix' => 'center']],
            [ListPricingTypes::class, ['nama' => 'start', 'unit' => 'center', 'rate_cards_count' => 'center', 'trigger' => 'center', 'minimum_hari' => 'center', 'billing_basis' => 'center']],
            [ListRateCards::class, ['product.kode' => 'start', 'tarif' => 'end', 'minimum' => 'end', 'pricingType.nama' => 'center']],
        ] as [$page, $alignments]) {
            $table = Livewire::test($page)->instance()->getTable();
            foreach ($alignments as $column => $alignment) {
                $this->assertSame($alignment, $table->getColumn($column)->getAlignment(), $page.': '.$column);
            }
        }
    }

    public function test_customer_can_be_edited_from_the_table_without_a_detail_drawer(): void
    {
        $this->actingAs(User::factory()->supervisor()->create());
        $customer = Customer::create(['kode' => 'EDIT-TABLE', 'nama' => 'PT Tabel', 'alamat' => 'Alamat awal']);
        $component = Livewire::test(ListCustomers::class);
        $table = $component->instance()->getTable();
        $this->assertNull($table->getRecordAction($customer));
        $this->assertNull($table->getRecordUrl($customer));
        $this->assertFalse($table->getAction('edit')->isModalSlideOver());
        $component->callTableAction('edit', $customer, data: ['alamat' => 'Alamat diperbarui'])
            ->assertHasNoTableActionErrors()->assertNoRedirect()
            ->assertSee('Alamat diperbarui');
        $this->assertSame('Alamat diperbarui', $customer->fresh()->alamat);
    }

    public function test_location_popup_preserves_canonical_coordinates_and_duplicate_validation(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $data = ['layout_format' => 'legacy', 'chamber' => '8', 'baris' => 3, 'kolom' => 5, 'kapasitas' => 12, 'status' => 'normal'];
        Livewire::test(ListLocations::class)->callAction('create', data: $data)
            ->assertHasNoActionErrors()->assertNoRedirect();
        $this->assertDatabaseHas('locations', ['kode' => '8-03-05', 'baris' => '03', 'kapasitas' => 12]);
        Livewire::test(ListLocations::class)->callAction('create', data: $data)->assertHasActionErrors(['kolom']);
        $this->assertSame(1, Location::count());
    }

    public function test_cage_popup_generates_unique_permanent_code_and_barcode(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $pallet = PalletType::create(['nama' => 'Popup Pallet', 'asset_code_prefix' => 'P', 'tare_kg' => 20]);
        foreach (['OLD-1', 'OLD-2'] as $old) {
            Livewire::test(ListCageAssets::class)
                ->callAction('create', data: ['pallet_type_id' => $pallet->id, 'kondisi' => 'baik', 'nomor_lama' => $old])
                ->assertHasNoActionErrors()->assertNoRedirect();
        }
        $this->assertSame(['P00001', 'P00002'], CageAsset::orderBy('kode')->pluck('kode')->all());
        $this->assertDatabaseHas('cage_assets', ['kode' => 'P00002', 'barcode' => 'P00002', 'nomor_lama' => 'OLD-2']);
    }

    public function test_cage_popup_only_disables_pallet_types_without_a_code_prefix(): void
    {
        $this->actingAs(User::factory()->supervisor()->create());
        $valid = PalletType::create(['nama' => 'Pallet Valid', 'asset_code_prefix' => 'C', 'tare_kg' => 20]);
        $legacy = PalletType::create(['nama' => 'Pallet Legacy', 'tare_kg' => 20]);
        $component = Livewire::test(ListCageAssets::class)->mountAction('create');
        $select = collect($component->instance()->getMountedActionForm()->getFlatComponents())
            ->first(fn ($field) => $field instanceof Select && $field->getName() === 'pallet_type_id');
        $options = collect($select->getSearchResultsForJs('Pallet'))->keyBy('value');
        $this->assertFalse($options[(string) $valid->id]['disabled']);
        $this->assertTrue($options[(string) $legacy->id]['disabled']);
    }

    public function test_admin_cannot_mount_price_creation_actions(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        foreach ([ListPricingTypes::class, ListRateCards::class] as $page) {
            Livewire::test($page)->assertForbidden();
        }
    }
}
