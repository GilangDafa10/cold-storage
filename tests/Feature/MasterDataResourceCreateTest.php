<?php

namespace Tests\Feature;

use App\Filament\Resources\CustomerResource\Pages\CreateCustomer;
use App\Filament\Resources\LocationResource\Pages\CreateLocation;
use App\Filament\Resources\PalletTypeResource\Pages\CreatePalletType;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Sebelum ini, Customer/PalletType/Location cuma pernah dites lewat
 * Eloquent langsung di tinker (bypass form Filament sepenuhnya) -- gap yang
 * sama seperti yang ketemu di Penimbangan. Ini nutup gap-nya: pastikan
 * create form sungguhan (lewat Livewire) benar-benar jalan, bukan cuma
 * modelnya.
 */
class MasterDataResourceCreateTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->actingAs(User::factory()->create());
    }

    public function test_create_customer_via_resource_form(): void
    {
        Livewire::test(CreateCustomer::class)
            ->fillForm(['master_search' => 'PT Uji', 'kode' => 'CUST1', 'nama' => 'PT Uji Coba'])
            ->call('create')
            ->assertHasNoFormErrors();

        $this->assertDatabaseHas('customers', ['kode' => 'CUST1']);
    }

    public function test_create_pallet_type_via_resource_form(): void
    {
        Livewire::test(CreatePalletType::class)
            ->fillForm(['nama' => 'Palet Uji', 'asset_code_prefix' => 'P', 'tare_kg' => 22.5])
            ->call('create')
            ->assertHasNoFormErrors();

        $this->assertDatabaseHas('pallet_types', ['nama' => 'Palet Uji']);
    }

    public function test_create_location_via_resource_form_with_defaults(): void
    {
        Livewire::test(CreateLocation::class)
            ->fillForm(['layout_format' => 'legacy', 'chamber' => '1', 'baris' => 1, 'kolom' => 1])
            ->call('create')
            ->assertHasNoFormErrors();

        $this->assertDatabaseHas('locations', ['kode' => '1-01-01', 'kapasitas' => 10, 'status' => 'normal']);
    }
}
