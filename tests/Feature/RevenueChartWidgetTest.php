<?php

namespace Tests\Feature;

use App\Filament\Widgets\RevenueChartWidget;
use App\Models\Customer;
use App\Models\Invoice;
use App\Models\User;
use App\RateCardMethod;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Livewire\Livewire;
use Tests\TestCase;

class RevenueChartWidgetTest extends TestCase
{
    use RefreshDatabase;

    protected function makeInvoice(Customer $customer, float $total, ?Carbon $createdAt = null): Invoice
    {
        $invoice = Invoice::create([
            'customer_id' => $customer->id,
            'metode' => RateCardMethod::PER_PALET_PERIODE->value,
            'periode_awal' => now()->toDateString(),
            'periode_akhir' => now()->addMonth()->toDateString(),
            'subtotal' => $total,
            'ppn' => 0,
            'total' => $total,
            'status' => 'terbit',
        ]);

        if ($createdAt) {
            $invoice->forceFill(['created_at' => $createdAt])->save();
        }

        return $invoice;
    }

    public function test_computes_six_months_of_totals_including_empty_months(): void
    {
        $this->actingAs(User::factory()->create());

        $customer = Customer::create(['kode' => 'CUST1', 'nama' => 'PT Uji']);

        $this->makeInvoice($customer, 100000, now());
        $this->makeInvoice($customer, 50000, now());
        $this->makeInvoice($customer, 200000, now()->subMonths(2));
        // Lebih dari 6 bulan lalu -- tidak boleh masuk hitungan.
        $this->makeInvoice($customer, 999999, now()->subMonths(8));

        $totals = Livewire::test(RevenueChartWidget::class)->instance()->computeMonthlyTotals();

        $this->assertCount(6, $totals);
        $this->assertSame(150000.0, end($totals));

        $values = array_values($totals);
        $this->assertSame(0.0, $values[0]); // bulan paling lama (5 bulan lalu), tidak ada data
        $this->assertSame(200000.0, $values[3]); // 2 bulan lalu
        $this->assertSame(150000.0, $values[5]); // bulan ini
    }

    public function test_hidden_from_roles_without_back_office_access(): void
    {
        $this->actingAs(User::factory()->forkliftDriver()->create());

        $this->assertFalse(RevenueChartWidget::canView());
    }
}
