<?php

namespace Tests\Feature;

use App\FifoMode;
use App\Filament\Pages\InboundWork;
use App\Filament\Resources\InboundOrderResource\Pages\CreateInboundOrder;
use App\Filament\Resources\ProductResource\Pages\CreateProduct;
use App\Filament\Resources\ProductResource\Pages\ListProducts;
use App\Models\Customer;
use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Verifikasi bahwa ->relationship() Select di dalam Filament Resource
 * CreateRecord page (ProductResource, InboundOrderResource) benar-benar
 * jalan lewat form sungguhan -- bukan cuma diasumsikan benar karena
 * ->relationship() dites di Penimbangan (custom Page tanpa record, ternyata
 * crash, sudah diperbaiki). Resource pages beda konteks (ada record kosong
 * yang di-bind CreateRecord), tapi tetap perlu dibuktikan, bukan diasumsikan.
 */
class ProductResourceCreateTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->actingAs(User::factory()->create());
    }

    public function test_create_product_via_resource_form_works_with_relationship_select(): void
    {
        $customer = Customer::create(['kode' => 'C1', 'nama' => 'PT Uji']);

        Livewire::test(CreateProduct::class)
            ->fillForm([
                'customer_id' => $customer->id,
                'master_search' => 'SKU',
                'kode' => 'SKU1',
                'deskripsi' => 'Produk Uji',
                'uom' => 'dus',
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $this->assertDatabaseHas('products', ['kode' => 'SKU1', 'customer_id' => $customer->id]);
    }

    /**
     * Review #1 D-1 (2026-08-31): kolom "Pallet Denomination" di Laporan
     * Stock by Location salah ambil dari nama jenis palet, karena field
     * standar dus/palet ini memang belum ada di master produk sama sekali.
     */
    public function test_pallet_denomination_field_is_saved_via_resource_form(): void
    {
        $customer = Customer::create(['kode' => 'C1', 'nama' => 'PT Uji']);

        Livewire::test(CreateProduct::class)
            ->fillForm([
                'customer_id' => $customer->id,
                'master_search' => 'SKU',
                'kode' => 'SKU1',
                'deskripsi' => 'Produk Uji',
                'uom' => 'dus',
                'pallet_denomination' => 40,
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $this->assertDatabaseHas('products', ['kode' => 'SKU1', 'pallet_denomination' => 40]);
    }

    public function test_master_selects_the_outbound_unit_and_preserves_existing_custom_units(): void
    {
        $customer = Customer::create(['kode' => 'C1', 'nama' => 'PT Uji']);
        $product = Product::create(['customer_id' => $customer->id, 'kode' => 'SKU', 'deskripsi' => 'Produk Lama', 'uom' => 'ikat']);
        $this->assertNull($product->outboundUnit());

        $list = Livewire::test(ListProducts::class);
        $list->callTableAction('edit', $product, data: ['deskripsi' => 'Produk Uji'])->assertHasNoTableActionErrors();
        $this->assertSame('ikat', $product->fresh()->uom);
        $list->callTableAction('edit', $product, data: ['uom' => 'typo'])->assertHasTableActionErrors(['uom' => 'in']);
        $list->callTableAction('edit', $product, data: ['uom' => 'kg'])->assertHasNoTableActionErrors();
        $this->assertSame('kg', $product->fresh()->outboundUnit());
    }

    public function test_outbound_unit_handles_legacy_spelling_and_requires_a_completed_sku(): void
    {
        foreach (array_keys(Product::OUTBOUND_UNITS) as $unit) {
            $product = new Product(['uom' => ' '.strtoupper($unit).' ']);
            $this->assertSame($unit, $product->outboundUnit());
        }
        $temporary = new Product(['uom' => 'kg', 'is_temporary' => true]);
        $this->assertNull($temporary->outboundUnit());
    }

    public function test_optional_fifo_override_is_saved_via_resource_form(): void
    {
        $customer = Customer::create(['kode' => 'C1', 'nama' => 'PT Uji']);

        Livewire::test(CreateProduct::class)
            ->fillForm([
                'customer_id' => $customer->id,
                'master_search' => 'SKU',
                'kode' => 'SKU-FIFO',
                'deskripsi' => 'Produk FIFO Ketat',
                'uom' => 'dus',
                'fifo_mode' => FifoMode::STRICT->value,
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $this->assertSame(FifoMode::STRICT, Product::where('kode', 'SKU-FIFO')->firstOrFail()->fifo_mode);
    }

    public function test_legacy_inbound_create_redirects_to_the_single_screen_workflow(): void
    {
        Livewire::test(CreateInboundOrder::class)
            ->assertRedirect(InboundWork::getUrl());
        $this->assertDatabaseCount('inbound_orders', 0);
    }
}
