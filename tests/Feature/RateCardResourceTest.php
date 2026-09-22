<?php

namespace Tests\Feature;

use App\Filament\Resources\RateCardResource\Pages\CreateRateCard;
use App\Models\Customer;
use App\Models\PricingType;
use App\Models\Product;
use App\Models\RateCard;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class RateCardResourceTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->actingAs(User::factory()->create());
    }

    public function test_create_rate_card_without_product_applies_to_all_products(): void
    {
        $customer = Customer::create(['kode' => 'CUST1', 'nama' => 'PT Uji']);
        $pricingType = PricingType::where('nama', 'Per Palet / Periode 30 Hari')->firstOrFail();

        Livewire::test(CreateRateCard::class)
            ->fillForm([
                'customer_id' => $customer->id,
                'product_id' => null,
                'pricing_type_id' => $pricingType->id,
                'tarif' => 150000,
                'minimum' => 150000,
                'biaya_handling' => 25000,
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $this->assertDatabaseHas('rate_cards', [
            'customer_id' => $customer->id,
            'product_id' => null,
            'pricing_type_id' => $pricingType->id,
        ]);
    }

    public function test_create_rate_card_with_product_override(): void
    {
        $customer = Customer::create(['kode' => 'CUST1', 'nama' => 'PT Uji']);
        $product = Product::create(['customer_id' => $customer->id, 'kode' => 'SKU1', 'deskripsi' => 'Produk Uji', 'uom' => 'dus']);
        $pricingType = PricingType::where('nama', 'Per Kg / Hari')->firstOrFail();

        Livewire::test(CreateRateCard::class)
            ->fillForm([
                'customer_id' => $customer->id,
                'product_id' => $product->id,
                'pricing_type_id' => $pricingType->id,
                'tarif' => 500,
                'minimum' => 0,
                'biaya_handling' => 0,
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $this->assertDatabaseHas('rate_cards', [
            'customer_id' => $customer->id,
            'product_id' => $product->id,
            'pricing_type_id' => $pricingType->id,
        ]);
    }

    public function test_duplicate_customer_product_pricing_type_is_rejected_by_form_validation(): void
    {
        $customer = Customer::create(['kode' => 'CUST1', 'nama' => 'PT Uji']);
        $pricingType = PricingType::where('nama', 'Per Kg / Periode 30 Hari')->firstOrFail();

        RateCard::create([
            'customer_id' => $customer->id,
            'product_id' => null,
            'pricing_type_id' => $pricingType->id,
            'tarif' => 1000,
            'minimum' => 0,
            'biaya_handling' => 0,
        ]);

        // NULL != NULL secara SQL, jadi ini murni divalidasi form
        // (RateCardResource ->unique() dengan modifyRuleUsing), bukan DB
        // constraint -- lihat komentar di migration rate_cards.
        Livewire::test(CreateRateCard::class)
            ->fillForm([
                'customer_id' => $customer->id,
                'product_id' => null,
                'pricing_type_id' => $pricingType->id,
                'tarif' => 2000,
                'minimum' => 0,
                'biaya_handling' => 0,
            ])
            ->call('create')
            ->assertHasFormErrors(['pricing_type_id' => 'unique']);

        $this->assertSame(1, RateCard::count());
    }

    public function test_same_pricing_type_different_product_is_allowed(): void
    {
        $customer = Customer::create(['kode' => 'CUST1', 'nama' => 'PT Uji']);
        $product = Product::create(['customer_id' => $customer->id, 'kode' => 'SKU1', 'deskripsi' => 'Produk Uji', 'uom' => 'dus']);
        $pricingType = PricingType::where('nama', 'Per Kg / Periode 30 Hari')->firstOrFail();

        RateCard::create([
            'customer_id' => $customer->id,
            'product_id' => null,
            'pricing_type_id' => $pricingType->id,
            'tarif' => 1000,
            'minimum' => 0,
            'biaya_handling' => 0,
        ]);

        // Beda product_id (override khusus SKU1) -- bukan duplikat, harus lolos.
        Livewire::test(CreateRateCard::class)
            ->fillForm([
                'customer_id' => $customer->id,
                'product_id' => $product->id,
                'pricing_type_id' => $pricingType->id,
                'tarif' => 2000,
                'minimum' => 0,
                'biaya_handling' => 0,
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $this->assertSame(2, RateCard::count());
    }
}
