<?php

namespace Tests\Feature;

use App\Filament\Resources\CustomerResource\Pages\ListCustomers;
use App\Models\Customer;
use App\Models\InboundOrder;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Regresi untuk test-dev-a.md #14: hapus Customer yang masih dipakai
 * InboundOrder (FK restrictOnDelete) dulu menghasilkan 500 error mentah.
 * GuardedDelete (app/Filament/Support/GuardedDelete.php) menangkap
 * QueryException itu dan mengubahnya jadi notifikasi gagal yang manusiawi,
 * tanpa menghapus data.
 */
class GuardedDeleteTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->actingAs(User::factory()->create());
    }

    public function test_deleting_customer_still_referenced_by_inbound_order_fails_gracefully(): void
    {
        $customer = Customer::create(['kode' => 'GDX1', 'nama' => 'PT Guarded Delete']);
        InboundOrder::create(['customer_id' => $customer->id, 'tanggal' => now()]);

        Livewire::test(ListCustomers::class)
            ->callTableAction('delete', $customer)
            ->assertNotified();

        $this->assertModelExists($customer);
    }

    public function test_deleting_unreferenced_customer_still_succeeds(): void
    {
        $customer = Customer::create(['kode' => 'GDX2', 'nama' => 'PT Boleh Dihapus']);

        Livewire::test(ListCustomers::class)
            ->callTableAction('delete', $customer)
            ->assertNotified();

        $this->assertModelMissing($customer);
    }
}
