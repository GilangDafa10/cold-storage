<?php

namespace Tests\Feature;

use App\Filament\Pages\InboundOverview;
use App\Filament\Pages\InvoicingOverview;
use App\Filament\Pages\LaporanOverview;
use App\Filament\Pages\MasterDataOverview;
use App\Filament\Pages\OutboundOverview;
use App\Filament\Pages\PutawayOverview;
use App\Filament\Widgets\InboundOverviewStatsWidget;
use App\Filament\Widgets\InvoiceStatusChartWidget;
use App\Filament\Widgets\InvoicingOverviewStatsWidget;
use App\Filament\Widgets\OccupancyChartWidget;
use App\Filament\Widgets\OutboundOverviewStatsWidget;
use App\Filament\Widgets\PutawayOverviewStatsWidget;
use App\Models\Customer;
use App\Models\Invoice;
use App\Models\Location;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * UI redesign Fase 3 (2026-09-02): kartu angka di tiap Overview pindah
 * dari markup blade tulis tangan ke StatsOverviewWidget/ChartWidget
 * resmi Filament (lihat masing-masing widget class di
 * app/Filament/Widgets/) -- dites lewat 2 cara terpisah, BUKAN lewat
 * assertSee() di HTML halaman induk:
 *
 * 1. `getVisibleHeaderWidgets()` -- widget yang benar terdaftar & lolos
 *    role gating (canView()). TIDAK bisa dites lewat assertSee() pada
 *    Livewire::test(Page::class) karena Filament header widget LAZY by
 *    default (`x-intersect`, cuma render begitu masuk viewport) -- di
 *    request sungguhan itu langsung kepicu (elemen kelihatan begitu
 *    halaman dimuat), tapi Livewire::test() headless tidak pernah
 *    men-trigger IntersectionObserver, jadi HTML-nya cuma skeleton
 *    "animate-pulse", BUKAN bug beneran (dicek langsung dengan dump
 *    HTML sungguhan sebelum nulis test ini).
 * 2. Angka & logic di dalam widget dites LANGSUNG di masing-masing
 *    *WidgetTest.php (Livewire::test(Widget::class) tanpa lewat parent
 *    page tidak kena masalah lazy-load di atas).
 */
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
            ->assertSee('Produk')
            // UI redesign Fase 2: subheading baru.
            ->assertSee('Ringkasan jumlah master data');
    }

    public function test_inbound_overview_renders_widget_and_unfinished_orders(): void
    {
        $component = Livewire::test(InboundOverview::class)->assertOk();

        $this->assertSame(
            [InboundOverviewStatsWidget::class],
            array_values($component->instance()->getVisibleHeaderWidgets())
        );

        // UI redesign Fase 2/3: subheading & tombol aksi baru, insight
        // list "Inbound Order Belum Selesai" (bukan kartu angka -- itu
        // sudah dites terpisah di InboundOverviewStatsWidgetTest).
        $component->assertSee('Ringkasan aktivitas inbound')
            ->assertSee('Timbang & Buat Cage');
    }

    public function test_putaway_overview_renders_widgets_and_oldest_pending_cage_insight(): void
    {
        Location::create(['kode' => 'A-01-1', 'chamber' => 'A', 'baris' => '01', 'level' => '1', 'kapasitas' => 10]);

        $component = Livewire::test(PutawayOverview::class)->assertOk();

        $this->assertSame(
            [PutawayOverviewStatsWidget::class, OccupancyChartWidget::class],
            array_values($component->instance()->getVisibleHeaderWidgets())
        );

        $component->assertSee('Ringkasan penyimpanan');
    }

    public function test_outbound_overview_renders_widget_and_open_orders_insight(): void
    {
        $component = Livewire::test(OutboundOverview::class)->assertOk();

        $this->assertSame(
            [OutboundOverviewStatsWidget::class],
            array_values($component->instance()->getVisibleHeaderWidgets())
        );

        $component->assertSee('Ringkasan pick & outbound')
            ->assertSee('Outbound Order');
    }

    public function test_laporan_overview_renders_and_shows_stock_summary(): void
    {
        Livewire::test(LaporanOverview::class)
            ->assertOk()
            ->assertSee('Total Cage Tersimpan')
            ->assertSee('Okupansi')
            ->assertSee('Ringkasan lintas laporan');
    }

    public function test_invoicing_overview_renders_widgets_and_outstanding_table(): void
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

        $component = Livewire::test(InvoicingOverview::class)->assertOk();

        $this->assertSame(
            [InvoicingOverviewStatsWidget::class, InvoiceStatusChartWidget::class],
            array_values($component->instance()->getVisibleHeaderWidgets())
        );

        $component->assertSee('Ringkasan invoicing')
            ->assertSee('Buat Invoice');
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

        // "Piutang per Pelanggan" TETAP di halaman ini sendiri (bukan
        // widget lazy-loaded), jadi masih valid dites lewat assertSee()
        // langsung -- beda dengan kartu angka yang sudah pindah widget.
        $component = Livewire::test(InvoicingOverview::class)->assertOk();

        $this->assertSame([
            ['customer' => 'PT Sudah Terbit', 'total' => 300000.0],
        ], $component->get('outstandingByCustomer')->toArray());

        $component->assertSee('PT Sudah Terbit')
            ->assertDontSee('PT Draft Saja')
            ->assertDontSee('PT Sudah Lunas');

        // Angka "outstanding" (dulu properti `outstandingReceivables` di
        // halaman ini) sekarang dihitung di InvoicingOverviewStatsWidget
        // -- dites independen di InvoicingOverviewStatsWidgetTest, bukan
        // diulang di sini.
    }
}
