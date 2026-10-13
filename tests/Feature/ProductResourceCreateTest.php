<?php

namespace Tests\Feature;

use App\FifoMode;
use App\Filament\Resources\InboundOrderResource\Pages\CreateInboundOrder;
use App\Filament\Resources\ProductResource\Pages\CreateProduct;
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
                'kode' => 'SKU1',
                'deskripsi' => 'Produk Uji',
                'uom' => 'dus',
                'pallet_denomination' => 40,
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $this->assertDatabaseHas('products', ['kode' => 'SKU1', 'pallet_denomination' => 40]);
    }

    public function test_optional_fifo_override_is_saved_via_resource_form(): void
    {
        $customer = Customer::create(['kode' => 'C1', 'nama' => 'PT Uji']);

        Livewire::test(CreateProduct::class)
            ->fillForm([
                'customer_id' => $customer->id,
                'kode' => 'SKU-FIFO',
                'deskripsi' => 'Produk FIFO Ketat',
                'uom' => 'dus',
                'fifo_mode' => FifoMode::STRICT->value,
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $this->assertSame(FifoMode::STRICT, Product::where('kode', 'SKU-FIFO')->firstOrFail()->fifo_mode);
    }

    public function test_create_inbound_order_via_resource_form_works_with_relationship_select(): void
    {
        $customer = Customer::create(['kode' => 'C1', 'nama' => 'PT Uji']);

        Livewire::test(CreateInboundOrder::class)
            ->fillForm([
                'customer_id' => $customer->id,
                'tanggal' => now()->toDateString(),
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $this->assertDatabaseCount('inbound_orders', 1);
    }
}
