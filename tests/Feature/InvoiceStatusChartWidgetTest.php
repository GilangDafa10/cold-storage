<?php

namespace Tests\Feature;

use App\Filament\Widgets\InvoiceStatusChartWidget;
use App\Models\Customer;
use App\Models\Invoice;
use App\Models\User;
use App\RateCardMethod;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class InvoiceStatusChartWidgetTest extends TestCase
{
    use RefreshDatabase;

    protected function makeInvoice(Customer $customer, string $status): Invoice
    {
        return Invoice::create([
            'customer_id' => $customer->id,
            'metode' => RateCardMethod::PER_PALET_PERIODE->value,
            'periode_awal' => now()->toDateString(),
            'periode_akhir' => now()->addMonth()->toDateString(),
            'subtotal' => 100000,
            'ppn' => 0,
            'total' => 100000,
            'status' => $status,
        ]);
    }

    public function test_computes_status_counts_for_doughnut(): void
    {
        $this->actingAs(User::factory()->create());

        $customer = Customer::create(['kode' => 'CUST1', 'nama' => 'PT Uji']);
        $this->makeInvoice($customer, 'draft');
        $this->makeInvoice($customer, 'terbit');
        $this->makeInvoice($customer, 'terbit');
        $this->makeInvoice($customer, 'lunas');
        $this->makeInvoice($customer, 'lunas');
        $this->makeInvoice($customer, 'lunas');

        $counts = Livewire::test(InvoiceStatusChartWidget::class)->instance()->computeCounts();

        $this->assertSame(['draft' => 1, 'terbit' => 2, 'lunas' => 3], $counts);
    }

    public function test_hidden_from_roles_without_back_office_access(): void
    {
        $this->actingAs(User::factory()->gateSecurity()->create());

        $this->assertFalse(InvoiceStatusChartWidget::canView());
    }
}
