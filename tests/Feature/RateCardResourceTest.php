<?php

namespace Tests\Feature;

use App\Filament\Resources\RateCardResource\Pages\CreateRateCard;
use App\Models\Customer;
use App\Models\Product;
use App\Models\User;
use App\RateCardMethod;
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

        Livewire::test(CreateRateCard::class)
            ->fillForm([
                'customer_id' => $customer->id,
                'product_id' => null,
                'metode' => RateCardMethod::PER_PALET_PERIODE->value,
                'tarif' => 150000,
                'minimum' => 150000,
                'biaya_handling' => 25000,
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $this->assertDatabaseHas('rate_cards', [
            'customer_id' => $customer->id,
            'product_id' => null,
            'metode' => RateCardMethod::PER_PALET_PERIODE->value,
        ]);
    }

    public function test_create_rate_card_with_product_override(): void
    {
        $customer = Customer::create(['kode' => 'CUST1', 'nama' => 'PT Uji']);
        $product = Product::create(['customer_id' => $customer->id, 'kode' => 'SKU1', 'deskripsi' => 'Produk Uji', 'uom' => 'dus']);

        Livewire::test(CreateRateCard::class)
            ->fillForm([
                'customer_id' => $customer->id,
                'product_id' => $product->id,
                'metode' => RateCardMethod::PER_KG_HARI->value,
                'tarif' => 500,
                'minimum' => 0,
                'biaya_handling' => 0,
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $this->assertDatabaseHas('rate_cards', [
            'customer_id' => $customer->id,
            'product_id' => $product->id,
            'metode' => RateCardMethod::PER_KG_HARI->value,
        ]);
    }

    public function test_duplicate_customer_product_metode_is_rejected_by_form_validation(): void
    {
        $customer = Customer::create(['kode' => 'CUST1', 'nama' => 'PT Uji']);

        \App\Models\RateCard::create([
            'customer_id' => $customer->id,
            'product_id' => null,
            'metode' => RateCardMethod::PER_KG_PERIODE->value,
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
                'metode' => RateCardMethod::PER_KG_PERIODE->value,
                'tarif' => 2000,
                'minimum' => 0,
                'biaya_handling' => 0,
            ])
            ->call('create')
            ->assertHasFormErrors(['metode' => 'unique']);

        $this->assertSame(1, \App\Models\RateCard::count());
    }

    public function test_same_metode_different_product_is_allowed(): void
    {
        $customer = Customer::create(['kode' => 'CUST1', 'nama' => 'PT Uji']);
        $product = Product::create(['customer_id' => $customer->id, 'kode' => 'SKU1', 'deskripsi' => 'Produk Uji', 'uom' => 'dus']);

        \App\Models\RateCard::create([
            'customer_id' => $customer->id,
            'product_id' => null,
            'metode' => RateCardMethod::PER_KG_PERIODE->value,
            'tarif' => 1000,
            'minimum' => 0,
            'biaya_handling' => 0,
        ]);

        // Beda product_id (override khusus SKU1) -- bukan duplikat, harus lolos.
        Livewire::test(CreateRateCard::class)
            ->fillForm([
                'customer_id' => $customer->id,
                'product_id' => $product->id,
                'metode' => RateCardMethod::PER_KG_PERIODE->value,
                'tarif' => 2000,
                'minimum' => 0,
                'biaya_handling' => 0,
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $this->assertSame(2, \App\Models\RateCard::count());
    }
}
