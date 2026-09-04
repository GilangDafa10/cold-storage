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

    public function test_computes_twelve_months_of_totals_for_year_period_including_empty_months(): void
    {
        $this->actingAs(User::factory()->create());

        $customer = Customer::create(['kode' => 'CUST1', 'nama' => 'PT Uji']);

        $this->makeInvoice($customer, 100000, now());
        $this->makeInvoice($customer, 50000, now());
        $this->makeInvoice($customer, 200000, now()->subMonths(2));
        // Lebih dari 12 bulan lalu -- di luar periode '1y', tidak boleh masuk.
        $this->makeInvoice($customer, 999999, now()->subMonths(13));

        $totals = Livewire::test(RevenueChartWidget::class, ['filters' => ['period' => '1y']])
            ->instance()->computeTotals();

        $this->assertCount(12, $totals);
        $this->assertSame(150000.0, end($totals));
        // Invoice 13 bulan lalu di luar jendela '1y' -- total keseluruhan
        // cuma dari 2 invoice bulan ini + 1 invoice 2 bulan lalu.
        $this->assertSame(350000.0, array_sum($totals));
    }

    public function test_computes_daily_totals_for_week_period(): void
    {
        $this->actingAs(User::factory()->create());

        $customer = Customer::create(['kode' => 'CUST1', 'nama' => 'PT Uji']);

        $this->makeInvoice($customer, 100000, now());
        $this->makeInvoice($customer, 50000, now()->subDays(3));
        // Di luar jendela 7 hari.
        $this->makeInvoice($customer, 999999, now()->subDays(10));

        $totals = Livewire::test(RevenueChartWidget::class, ['filters' => ['period' => '7d']])
            ->instance()->computeTotals();

        $this->assertCount(7, $totals);
        $this->assertSame(100000.0, end($totals));
        $this->assertSame(150000.0, array_sum($totals)); // invoice 10 hari lalu tidak ikut
    }

    public function test_heading_follows_the_selected_period(): void
    {
        $this->actingAs(User::factory()->create());

        $component = Livewire::test(RevenueChartWidget::class, ['filters' => ['period' => '30d']]);

        $this->assertSame('Total Invoice — 30 Hari Terakhir', $component->instance()->getHeading());
    }

    public function test_hidden_from_roles_without_back_office_access(): void
    {
        $this->actingAs(User::factory()->forkliftDriver()->create());

        $this->assertFalse(RevenueChartWidget::canView());
    }
}
