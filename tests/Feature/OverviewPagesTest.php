<?php

namespace Tests\Feature;

use App\Filament\Pages\InboundOverview;
use App\Filament\Pages\InvoicingOverview;
use App\Filament\Pages\LaporanOverview;
use App\Filament\Pages\MasterDataOverview;
use App\Filament\Pages\OutboundOverview;
use App\Filament\Pages\PutawayOverview;
use App\Models\Customer;
use App\Models\Invoice;
use App\Models\Location;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class OverviewPagesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->actingAs(User::factory()->create());
    }

    public function test_master_data_overview_renders_and_counts_records(): void
    {
        Customer::create(['kode' => 'CUST1', 'nama' => 'PT Uji']);

        Livewire::test(MasterDataOverview::class)
            ->assertOk()
            ->assertSet('totalCustomers', 1)
            // Review #1 3.5: label "Customer" diterjemahkan ke "Pelanggan".
            ->assertSee('Pelanggan')
            ->assertSee('Produk');
    }

    public function test_inbound_overview_renders_and_counts_today_data(): void
    {
        Livewire::test(InboundOverview::class)
            ->assertOk()
            ->assertSee('Inbound Order Hari Ini')
            ->assertSee('Cage Dibuat Hari Ini');
    }

    public function test_putaway_overview_renders_and_shows_occupancy(): void
    {
        Location::create(['kode' => 'A-01-1', 'chamber' => 'A', 'baris' => '01', 'level' => '1', 'kapasitas' => 10]);

        Livewire::test(PutawayOverview::class)
            ->assertOk()
            ->assertSee('Cage Menunggu Putaway')
            ->assertSee('Okupansi');
    }

    public function test_outbound_overview_renders_and_counts_picks(): void
    {
        Livewire::test(OutboundOverview::class)
            ->assertOk()
            ->assertSee('Outbound Order Hari Ini')
            ->assertSee('Pick Menunggu');
    }

    public function test_laporan_overview_renders_and_shows_stock_summary(): void
    {
        Livewire::test(LaporanOverview::class)
            ->assertOk()
            ->assertSee('Total Cage Tersimpan')
            ->assertSee('Okupansi');
    }

    public function test_invoicing_overview_renders_and_counts_invoices(): void
    {
        $customer = Customer::create(['kode' => 'CUST1', 'nama' => 'PT Uji']);
        Invoice::create([
            'customer_id' => $customer->id,
            'no' => 'INV-TEST-0001',
            'status' => 'draft',
            'metode' => 'per_palet_periode',
            'periode_awal' => now()->toDateString(),
            'periode_akhir' => now()->addMonth()->toDateString(),
            'subtotal' => 100000,
            'ppn' => 0,
            'total' => 100000,
        ]);

        Livewire::test(InvoicingOverview::class)
            ->assertOk()
            ->assertSet('draftInvoices', 1)
            ->assertSee('Draft')
            ->assertSee('Piutang Belum Lunas');
    }

    public function test_outstanding_receivables_only_counts_terbit_not_draft_or_lunas(): void
    {
        // Review #1 D-5: dulu whereIn(['draft', 'terbit']) -- invoice
        // Draft belum ditagihkan ke customer jadi belum benar-benar
        // piutang (prd.md §9.2). Lunas juga harus dikecualikan (sudah
        // dibayar). Cuma Terbit yang dihitung.
        $customerA = Customer::create(['kode' => 'CUSTA', 'nama' => 'PT Draft Saja']);
        $customerB = Customer::create(['kode' => 'CUSTB', 'nama' => 'PT Sudah Terbit']);
        $customerC = Customer::create(['kode' => 'CUSTC', 'nama' => 'PT Sudah Lunas']);

        $makeInvoice = fn (Customer $customer, string $status, float $total) => Invoice::create([
            'customer_id' => $customer->id,
            'no' => 'INV-TEST-'.$customer->kode,
            'status' => $status,
            'metode' => 'per_palet_periode',
            'periode_awal' => now()->toDateString(),
            'periode_akhir' => now()->addMonth()->toDateString(),
            'subtotal' => $total,
            'ppn' => 0,
            'total' => $total,
        ]);

        $makeInvoice($customerA, 'draft', 500000);
        $makeInvoice($customerB, 'terbit', 300000);
        $makeInvoice($customerC, 'lunas', 700000);

        $component = Livewire::test(InvoicingOverview::class)->assertOk();

        $component->assertSet('outstandingReceivables', 300000.0);
        $this->assertSame([
            ['customer' => 'PT Sudah Terbit', 'total' => 300000.0],
        ], $component->get('outstandingByCustomer')->toArray());

        $component->assertSee('PT Sudah Terbit')
            ->assertDontSee('PT Draft Saja')
            ->assertDontSee('PT Sudah Lunas');
    }
}
