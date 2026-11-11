<?php

namespace Tests\Feature;

use App\FifoMode;
use App\Filament\Resources\CustomerResource\Pages\CreateCustomer;
use App\Filament\Resources\CustomerResource\Pages\EditCustomer;
use App\Models\Customer;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Aturan pengambilan default per pelanggan. Produk boleh memiliki
 * override tersendiri; default pelanggan baru adalah kelompok kedatangan.
 */
class CustomerResourceTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->actingAs(User::factory()->create());
    }

    public function test_new_customer_defaults_to_arrival_window_mode(): void
    {
        Livewire::test(CreateCustomer::class)
            ->fillForm(['master_search' => 'PT Uji', 'kode' => 'CUST1', 'nama' => 'PT Uji'])
            ->call('create')
            ->assertHasNoFormErrors();

        $customer = Customer::firstOrFail();
        $this->assertSame(FifoMode::ARRIVAL_WINDOW, $customer->fifo_mode);
    }

    public function test_fifo_mode_can_be_changed_to_fefo(): void
    {
        $customer = Customer::create(['kode' => 'CUST1', 'nama' => 'PT Uji']);
        $this->assertSame(FifoMode::ARRIVAL_WINDOW, $customer->fresh()->fifo_mode, 'default kolom DB harus kelompok kedatangan');

        Livewire::test(EditCustomer::class, ['record' => $customer->getRouteKey()])
            ->fillForm(['fifo_mode' => 'fefo'])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame(FifoMode::FEFO, $customer->fresh()->fifo_mode);
    }
}
