<?php

namespace Tests\Feature;

use App\Filament\Widgets\InvoicingOverviewStatsWidget;
use App\Models\Customer;
use App\Models\Invoice;
use App\Models\User;
use App\RateCardMethod;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Livewire\Livewire;
use Tests\TestCase;

class InvoicingOverviewStatsWidgetTest extends TestCase
{
    use RefreshDatabase;

    protected function makeInvoice(Customer $customer, string $status, float $total, ?Carbon $createdAt = null): Invoice
    {
        $invoice = Invoice::create([
            'customer_id' => $customer->id,
            'metode' => RateCardMethod::PER_PALET_PERIODE->value,
            'periode_awal' => now()->toDateString(),
            'periode_akhir' => now()->addMonth()->toDateString(),
            'subtotal' => $total,
            'ppn' => 0,
            'total' => $total,
            'status' => $status,
        ]);

        if ($createdAt) {
            $invoice->forceFill(['created_at' => $createdAt])->save();
        }

        return $invoice;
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

        $this->assertSame(1, $stats['draft']);
        $this->assertSame(2, $stats['terbit']);
        $this->assertSame(1, $stats['lunas']);
        // Review #1 D-5: cuma Terbit yang dihitung piutang -- Draft belum
        // ditagihkan, Lunas sudah dibayar.
        $this->assertSame(250000.0, $stats['outstanding']);
    }

    public function test_invoice_count_is_scoped_to_selected_period_with_comparison(): void
    {
        $this->actingAs(User::factory()->create());

        $customer = Customer::create(['kode' => 'CUST1', 'nama' => 'PT Uji']);

        // Hari ini: 2 invoice.
        $this->makeInvoice($customer, 'terbit', 100000, now());
        $this->makeInvoice($customer, 'draft', 50000, now());
        // Kemarin: 1 invoice -- pembanding periode 'today'.
        $this->makeInvoice($customer, 'lunas', 300000, now()->subDay());

        $stats = Livewire::test(InvoicingOverviewStatsWidget::class, ['filters' => ['period' => 'today']])
            ->instance()->computeStats();

        $this->assertSame(2, $stats['invoices']['current']);
        $this->assertSame(1, $stats['invoices']['previous']);
    }

    public function test_time_bound_card_title_follows_the_selected_period_snapshot_cards_do_not(): void
    {
        $this->actingAs(User::factory()->create());

        $html = Livewire::test(InvoicingOverviewStatsWidget::class, ['filters' => ['period' => '30d']])->html();

        $this->assertStringContainsString('Invoice 30 Hari', $html);
        $this->assertStringNotContainsString('Invoice Bulan Ini', $html);

        // Snapshot -- tidak ikut berubah judulnya.
        $this->assertStringContainsString('Draft', $html);
        $this->assertStringContainsString('Terbit', $html);
        $this->assertStringContainsString('Lunas', $html);
        $this->assertStringContainsString('Posisi saat ini', $html);
    }

    public function test_hidden_from_roles_without_back_office_access(): void
    {
        $this->actingAs(User::factory()->forkliftDriver()->create());

        $this->assertFalse(InvoicingOverviewStatsWidget::canView());
    }
}
