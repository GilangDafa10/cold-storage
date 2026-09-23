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
 * Revisi lanjutan #4 (2026-09-23, acceptance checklist §18): opsi FIFO/
 * FEFO per customer -- lihat App\FifoMode & App\Services\FifoService.
 */
class CustomerResourceTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->actingAs(User::factory()->create());
    }

    public function test_new_customer_defaults_to_fifo_mode(): void
    {
        Livewire::test(CreateCustomer::class)
            ->fillForm(['kode' => 'CUST1', 'nama' => 'PT Uji'])
            ->call('create')
            ->assertHasNoFormErrors();

        $customer = Customer::firstOrFail();
        $this->assertSame(FifoMode::FIFO, $customer->fifo_mode);
    }

    public function test_fifo_mode_can_be_changed_to_fefo(): void
    {
        $customer = Customer::create(['kode' => 'CUST1', 'nama' => 'PT Uji']);
        $this->assertSame(FifoMode::FIFO, $customer->fresh()->fifo_mode, 'default kolom DB (bukan default form) harus tetap fifo');

        Livewire::test(EditCustomer::class, ['record' => $customer->getRouteKey()])
            ->fillForm(['fifo_mode' => 'fefo'])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame(FifoMode::FEFO, $customer->fresh()->fifo_mode);
    }
}
