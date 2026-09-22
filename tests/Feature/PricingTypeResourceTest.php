<?php

namespace Tests\Feature;

use App\Filament\Resources\PricingTypeResource\Pages\CreatePricingType;
use App\Models\PricingType;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class PricingTypeResourceTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->actingAs(User::factory()->create());
    }

    public function test_migration_seeds_the_three_legacy_pricing_types(): void
    {
        // Revisi P0 Item 4 (2026-09-22): pengganti App\RateCardMethod --
        // ketiga baris ini WAJIB ada dari migrasi supaya rate_cards lama
        // (yang sebelumnya pakai enum) bisa dibackfill.
        $this->assertDatabaseHas('pricing_types', ['nama' => 'Per Palet / Periode 30 Hari', 'billing_basis' => 'period_based', 'qty_basis' => 'flat']);
        $this->assertDatabaseHas('pricing_types', ['nama' => 'Per Kg / Hari', 'billing_basis' => 'per_event_per_day', 'qty_basis' => 'net_kg']);
        $this->assertDatabaseHas('pricing_types', ['nama' => 'Per Kg / Periode 30 Hari', 'billing_basis' => 'period_based', 'qty_basis' => 'net_kg']);
    }

    public function test_admin_can_create_a_new_pricing_type_freely(): void
    {
        Livewire::test(CreatePricingType::class)
            ->fillForm([
                'nama' => 'Per Meter Kubik / Bulan',
                'unit' => 'm3/bulan',
                'billing_basis' => 'period_based',
                'qty_basis' => 'flat',
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $this->assertDatabaseHas('pricing_types', [
            'nama' => 'Per Meter Kubik / Bulan',
            'unit' => 'm3/bulan',
            'billing_basis' => 'period_based',
        ]);
    }

    public function test_duplicate_nama_is_rejected(): void
    {
        PricingType::where('nama', 'Per Kg / Hari')->firstOrFail();

        Livewire::test(CreatePricingType::class)
            ->fillForm([
                'nama' => 'Per Kg / Hari',
                'unit' => 'kg/hari',
                'billing_basis' => 'per_event_per_day',
                'qty_basis' => 'net_kg',
            ])
            ->call('create')
            ->assertHasFormErrors(['nama' => 'unique']);
    }

    public function test_billing_basis_and_qty_basis_are_required(): void
    {
        Livewire::test(CreatePricingType::class)
            ->fillForm([
                'nama' => 'Tarif Baru',
                'unit' => 'unit',
                'billing_basis' => null,
                'qty_basis' => null,
            ])
            ->call('create')
            ->assertHasFormErrors(['billing_basis' => 'required', 'qty_basis' => 'required']);
    }
}
