<?php

namespace Tests\Feature;

use App\Filament\Resources\PricingTypeResource;
use App\Filament\Resources\PricingTypeResource\Pages\ListPricingTypes;
use App\Filament\Resources\RateCardResource\Pages\ListRateCards;
use App\Models\ActivityLog;
use App\Models\Customer;
use App\Models\PricingType;
use App\Models\RateCard;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\TestCase;

class PricingCatalogTest extends TestCase
{
    use RefreshDatabase;

    public function test_normalization_previews_archives_known_aliases_and_preserves_existing_agreements(): void
    {
        $this->actingAs(User::factory()->create());
        $original = PricingType::where('nama', 'Storage - KG Daily')->sole();
        $alias = PricingType::create($original->only(['unit', 'billing_basis', 'qty_basis', 'minimum_hari']) + ['nama' => 'Storage Day']);
        $customer = Customer::create(['kode' => 'CAT', 'nama' => 'Catalog QA']);
        $card = RateCard::create(['customer_id' => $customer->id, 'pricing_type_id' => $alias->id, 'tarif' => 17.5, 'minimum' => 0]);
        $customer->update(['default_pricing_type_id' => $alias->id]);
        $before = $card->fresh()->getAttributes();
        $this->artisan('pricing:normalize-catalog')->assertSuccessful();
        $this->assertNull($alias->fresh()->archived_at);
        $this->assertNull($original->fresh()->kode);
        $this->artisan('pricing:normalize-catalog', ['--apply' => true])->assertSuccessful();
        $this->assertNotNull($alias->fresh()->archived_at);
        $this->assertSame('ST-KGD', $original->fresh()->kode);
        $this->assertSame($before, $card->fresh()->getAttributes());
        $this->assertSame($alias->id, $customer->fresh()->default_pricing_type_id);
        $this->assertSame($alias->id, $card->fresh()->pricingType->id);
        Livewire::test(ListPricingTypes::class)->assertCanSeeTableRecords([$original])->assertCanNotSeeTableRecords([$alias])
            ->filterTable('archived_at', false)->assertCanSeeTableRecords([$alias]);
        $logs = ActivityLog::count();
        $this->artisan('pricing:normalize-catalog', ['--apply' => true])->assertSuccessful();
        $this->assertSame($logs, ActivityLog::count());
        $card->update(['tarif' => 18]); // Existing contracts remain editable.
        $this->expectException(ValidationException::class);
        RateCard::create(['customer_id' => $customer->id, 'pricing_type_id' => $alias->id, 'tarif' => 20]);
    }

    public function test_existing_rate_with_an_archived_type_can_still_be_edited(): void
    {
        $this->actingAs(User::factory()->supervisor()->create());
        $customer = Customer::create(['kode' => 'ARCHIVE', 'nama' => 'Pelanggan tarif lama']);
        $type = PricingType::where('nama', 'Storage - KG Daily')->firstOrFail();
        $card = RateCard::create(['customer_id' => $customer->id, 'pricing_type_id' => $type->id, 'tarif' => 100, 'minimum' => 0]);
        $type->update(['archived_at' => now()]);

        Livewire::test(ListRateCards::class)
            ->callTableAction('edit', $card, data: ['tarif' => 110])
            ->assertHasNoTableActionErrors();

        $this->assertSame($type->id, $card->fresh()->pricing_type_id);
        $this->assertEquals(110, $card->fresh()->tarif);
    }

    public function test_hourly_types_are_labelled_and_saved_as_order_hours(): void
    {
        $this->actingAs(User::factory()->create());
        foreach (['plug_in', 'overtime'] as $trigger) {
            $type = PricingType::create(['nama' => 'Hourly '.$trigger, 'unit' => 'KG', 'billing_basis' => 'transaction', 'trigger' => $trigger, 'qty_basis' => 'net_kg']);
            $this->assertSame('Hour', $type->fresh()->unit);
            $this->assertSame('flat', $type->fresh()->qty_basis);
            $this->assertSame(['flat' => 'Durasi layanan (jam per truk / order)'], PricingTypeResource::qtyBasisOptions($trigger));
        }
        Livewire::test(ListPricingTypes::class)->assertSee('Durasi layanan (jam per truk / order)');
    }

    public function test_conflicting_alias_rules_abort_the_entire_catalog_change(): void
    {
        PricingType::create(['nama' => 'Storage Day', 'unit' => 'KG', 'billing_basis' => 'per_event_per_day', 'qty_basis' => 'net_kg', 'minimum_hari' => 20]);
        try {
            $this->artisan('pricing:normalize-catalog', ['--apply' => true]);
            $this->fail('Conflicting rules must not be archived.');
        } catch (ValidationException $exception) {
            $this->assertStringContainsString('Aturan alias berbeda', $exception->getMessage());
        }
        $this->assertSame(0, PricingType::whereNotNull('kode')->count());
        $this->assertSame(0, PricingType::whereNotNull('archived_at')->count());
    }
}
