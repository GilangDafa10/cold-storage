<?php

namespace Tests\Feature;

use App\Filament\Widgets\InvoicingOverviewStatsWidget;
use App\Models\Customer;
use App\Models\Invoice;
use App\Models\User;
use App\RateCardMethod;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class InvoicingOverviewStatsWidgetTest extends TestCase
{
    use RefreshDatabase;

    protected function makeInvoice(Customer $customer, string $status, float $total): Invoice
    {
        return Invoice::create([
            'customer_id' => $customer->id,
            'metode' => RateCardMethod::PER_PALET_PERIODE->value,
            'periode_awal' => now()->toDateString(),
            'periode_akhir' => now()->addMonth()->toDateString(),
            'subtotal' => $total,
            'ppn' => 0,
            'total' => $total,
            'status' => $status,
        ]);
    }

    public function test_computes_status_breakdown_and_outstanding_terbit_only(): void
    {
        $this->actingAs(User::factory()->create());

        $customer = Customer::create(['kode' => 'CUST1', 'nama' => 'PT Uji']);

        $this->makeInvoice($customer, 'draft', 100000);
        $this->makeInvoice($customer, 'terbit', 200000);
        $this->makeInvoice($customer, 'terbit', 50000);
        $this->makeInvoice($customer, 'lunas', 300000);

        $stats = Livewire::test(InvoicingOverviewStatsWidget::class)->instance()->computeStats();

        $this->assertSame(4, $stats['invoices_this_month']);
        $this->assertSame(1, $stats['draft']);
        $this->assertSame(2, $stats['terbit']);
        $this->assertSame(1, $stats['lunas']);
        // Review #1 D-5: cuma Terbit yang dihitung piutang -- Draft belum
        // ditagihkan, Lunas sudah dibayar.
        $this->assertSame(250000.0, $stats['outstanding']);
    }

    public function test_hidden_from_roles_without_back_office_access(): void
    {
        $this->actingAs(User::factory()->forkliftDriver()->create());

        $this->assertFalse(InvoicingOverviewStatsWidget::canView());
    }
}
