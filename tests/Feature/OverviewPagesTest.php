<?php

namespace Tests\Feature;

use App\CageStatus;
use App\Filament\Pages\InboundOverview;
use App\Filament\Pages\InvoicingOverview;
use App\Filament\Pages\LaporanOverview;
use App\Filament\Pages\MasterDataOverview;
use App\Filament\Pages\OutboundOverview;
use App\Filament\Pages\PutawayOverview;
use App\Filament\Widgets\InboundOverviewStatsWidget;
use App\Filament\Widgets\InboundTrendChartWidget;
use App\Filament\Widgets\InvoiceStatusChartWidget;
use App\Filament\Widgets\InvoicingOverviewStatsWidget;
use App\Filament\Widgets\OccupancyChartWidget;
use App\Filament\Widgets\OutboundOverviewStatsWidget;
use App\Filament\Widgets\OutboundTrendChartWidget;
use App\Filament\Widgets\PutawayInflowChartWidget;
use App\Filament\Widgets\PutawayOverviewStatsWidget;
use App\Filament\Widgets\RevenueChartWidget;
use App\Models\Cage;
use App\Models\Customer;
use App\Models\InboundOrder;
use App\Models\Invoice;
use App\Models\Location;
use App\Models\PalletType;
use App\Models\Product;
use App\Models\RateCard;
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

    protected function makeCage(array $overrides = []): Cage
    {
        $customer = $overrides['customer'] ?? Customer::create(['kode' => 'C'.rand(100000, 999999), 'nama' => 'PT Uji']);
        $product = $overrides['product'] ?? Product::create(['customer_id' => $customer->id, 'kode' => 'SKU1', 'deskripsi' => 'Produk Uji', 'uom' => 'dus']);
        $pallet = PalletType::create(['nama' => 'Palet '.rand(100000, 999999), 'tare_kg' => 20]);
        $order = $overrides['inboundOrder'] ?? InboundOrder::create(['customer_id' => $customer->id, 'tanggal' => now()]);

        unset($overrides['customer'], $overrides['product'], $overrides['inboundOrder']);

        $defaults = [
            'cage_id' => 'CG-'.rand(1000000, 9999999),
            'barcode' => 'CG-'.rand(1000000, 9999999),
            'inbound_id' => $order->id,
            'product_id' => $product->id,
            'customer_id' => $customer->id,
            'jumlah_dus_awal' => 10,
            'jumlah_dus_sisa' => 10,
            'pallet_type_id' => $pallet->id,
            'gross_kg' => 120,
            'tare_kg' => 20,
            'net_kg' => 100,
            'lot_no' => 'LOT1',
            'status' => CageStatus::STORED,
            'stock_status' => 'Normal',
            'tgl_masuk' => now()->toDateString(),
        ];

        return Cage::create(array_merge($defaults, $overrides));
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
            [InboundOverviewStatsWidget::class, InboundTrendChartWidget::class],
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
            [PutawayOverviewStatsWidget::class, OccupancyChartWidget::class, PutawayInflowChartWidget::class],
            array_values($component->instance()->getVisibleHeaderWidgets())
        );

        $component->assertSee('Ringkasan penyimpanan');
    }

    public function test_outbound_overview_renders_widget_and_open_orders_insight(): void
    {
        $component = Livewire::test(OutboundOverview::class)->assertOk();

        $this->assertSame(
            [OutboundOverviewStatsWidget::class, OutboundTrendChartWidget::class],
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
            [InvoicingOverviewStatsWidget::class, InvoiceStatusChartWidget::class, RevenueChartWidget::class],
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

        // Insight batch (2026-09-02): "Top Pelanggan Tahun Ini" SENGAJA
        // beda cakupan -- SEMUA status, bukan cuma Terbit (lihat komentar
        // di InvoicingOverview.php) -- jadi PT Draft Saja & PT Sudah
        // Lunas MEMANG seharusnya muncul DI SITU (bukan lagi di-assert
        // "tidak muncul sama sekali di halaman" seperti sebelum insight
        // ini ada -- assertDontSee page-wide yang lama jadi salah kalau
        // dipertahankan apa adanya, karena sekarang ada 2 tabel dengan
        // cakupan status berbeda pada halaman yang sama).
        $this->assertSame([
            ['customer' => 'PT Sudah Lunas', 'total' => 700000.0],
            ['customer' => 'PT Draft Saja', 'total' => 500000.0],
            ['customer' => 'PT Sudah Terbit', 'total' => 300000.0],
        ], $component->get('topCustomersByValueThisYear')->toArray());

        // Angka "outstanding" (dulu properti `outstandingReceivables` di
        // halaman ini) sekarang dihitung di InvoicingOverviewStatsWidget
        // -- dites independen di InvoicingOverviewStatsWidgetTest, bukan
        // diulang di sini.
    }

    public function test_inbound_overview_shows_top_suppliers_this_month_only(): void
    {
        $customer = Customer::create(['kode' => 'CUST1', 'nama' => 'PT Uji']);

        InboundOrder::create(['customer_id' => $customer->id, 'tanggal' => now(), 'supplier' => 'Supplier A']);
        InboundOrder::create(['customer_id' => $customer->id, 'tanggal' => now(), 'supplier' => 'Supplier A']);
        InboundOrder::create(['customer_id' => $customer->id, 'tanggal' => now(), 'supplier' => 'Supplier B']);
        // Bulan lalu -- tidak boleh masuk hitungan "bulan ini".
        InboundOrder::create(['customer_id' => $customer->id, 'tanggal' => now()->subMonth(), 'supplier' => 'Supplier A']);
        // Tanpa supplier -- diabaikan, bukan dihitung sebagai baris kosong.
        InboundOrder::create(['customer_id' => $customer->id, 'tanggal' => now(), 'supplier' => null]);

        $component = Livewire::test(InboundOverview::class)->assertOk();

        $this->assertSame([
            ['supplier' => 'Supplier A', 'jumlah_order' => 2],
            ['supplier' => 'Supplier B', 'jumlah_order' => 1],
        ], $component->get('topSuppliersThisMonth')->toArray());

        $component->assertSee('Top Supplier Bulan Ini')->assertSee('Supplier A');
    }

    public function test_putaway_overview_shows_chamber_occupancy_and_hold_damaged_cages_in_storage(): void
    {
        Location::create(['kode' => 'A-01-1', 'chamber' => 'A', 'kapasitas' => 2]);
        Location::create(['kode' => 'B-01-1', 'chamber' => 'B', 'kapasitas' => 5]);

        $chamberA = Location::first();
        $damagedCage = $this->makeCage(['status' => CageStatus::STORED, 'stock_status' => 'Damaged', 'location_id' => $chamberA->id]);
        // PENDING (belum di-putaway) -- TIDAK masuk "di gudang".
        $this->makeCage(['status' => CageStatus::PENDING, 'stock_status' => 'Hold']);

        $component = Livewire::test(PutawayOverview::class)->assertOk();

        $byChamber = $component->get('occupancyByChamber')->keyBy('chamber');
        $this->assertSame(1, $byChamber['A']['terpakai']);
        $this->assertSame(2, $byChamber['A']['kapasitas']);
        $this->assertSame(0, $byChamber['B']['terpakai']);

        $holdDamaged = $component->get('holdDamagedCagesInStorage');
        $this->assertCount(1, $holdDamaged);
        $this->assertSame($damagedCage->id, $holdDamaged->first()->id);

        $component->assertSee('Okupansi per Chamber')->assertSee('Cage Hold / Damaged di Gudang');

        // Bug ditemukan & diperbaiki (2026-09-02, sweep menyeluruh): bar
        // okupansi per chamber SEBELUMNYA tidak kelihatan sama sekali --
        // class Tailwind (bg-danger-500 dkk) yang dipakai tidak ada di
        // compiled CSS Filament (tidak ada build Tailwind sendiri di
        // project ini yang men-scan blade kita). Assert di sini bukan
        // cuma "kartunya ada", tapi bar-nya BENERAN punya warna (inline
        // style, bukan class yang silent no-op) -- supaya kalau
        // seseorang nanti tanpa sadar ganti balik ke class Tailwind
        // biasa, test ini gagal duluan sebelum ketauan manual di browser.
        $html = $component->html();
        $this->assertStringContainsString('background-color: rgb(var(--success-500))', $html);
        $this->assertStringNotContainsString('bg-danger-500', $html);
        $this->assertStringNotContainsString('bg-success-500', $html);
        $this->assertStringNotContainsString('bg-warning-500', $html);

        // Bug ditemukan & diperbaiki (2026-09-02): "Umur" dulu nampilin
        // desimal mentah (mis. "7.431418949213 hari") karena
        // diffInDays(now()) -- pastikan hasilnya sekarang bilangan bulat.
        // Regex disempitkan ke pola "<angka> hari" spesifik (bukan cek
        // seluruh HTML halaman buat "angka desimal manapun") -- HTML
        // Livewire penuh angka desimal lain yang tidak terkait sama
        // sekali (checksum, data chart, dst), assertion global bakal
        // false-positive di situ.
        $this->assertMatchesRegularExpression('/\d+ hari/', $html);
        $this->assertDoesNotMatchRegularExpression('/\d+\.\d+ hari/', $html);
    }

    public function test_invoicing_overview_computes_aging_buckets_from_periode_akhir(): void
    {
        $customer = Customer::create(['kode' => 'CUST1', 'nama' => 'PT Uji']);

        $makeTerbit = fn (int $periodeAkhirDaysAgo, float $total) => Invoice::create([
            'customer_id' => $customer->id,
            'metode' => 'per_palet_periode',
            'periode_awal' => now()->subDays($periodeAkhirDaysAgo + 30),
            'periode_akhir' => now()->subDays($periodeAkhirDaysAgo),
            'subtotal' => $total, 'ppn' => 0, 'total' => $total, 'status' => 'terbit',
        ]);

        $makeTerbit(10, 100000);  // bucket 0-30
        $makeTerbit(45, 200000);  // bucket 31-60
        $makeTerbit(75, 300000);  // bucket 61-90
        $makeTerbit(120, 400000); // bucket 90+

        $component = Livewire::test(InvoicingOverview::class)->assertOk();

        $buckets = $component->get('agingBuckets');
        $this->assertSame(100000.0, $buckets['0-30']);
        $this->assertSame(200000.0, $buckets['31-60']);
        $this->assertSame(300000.0, $buckets['61-90']);
        $this->assertSame(400000.0, $buckets['90+']);

        $component->assertSee('Aging Piutang');
    }

    public function test_master_data_overview_lists_customers_without_rate_card(): void
    {
        $withRateCard = Customer::create(['kode' => 'CUST1', 'nama' => 'PT Ada Tarif']);
        RateCard::create(['customer_id' => $withRateCard->id, 'metode' => 'per_palet_periode', 'tarif' => 100000]);

        $withoutRateCard = Customer::create(['kode' => 'CUST2', 'nama' => 'PT Belum Ada Tarif']);

        $component = Livewire::test(MasterDataOverview::class)->assertOk();

        $customers = $component->get('customersWithoutRateCard');
        $this->assertCount(1, $customers);
        $this->assertSame($withoutRateCard->id, $customers->first()->id);

        $component->assertSee('Pelanggan Tanpa Master Tarif')->assertSee('PT Belum Ada Tarif');
    }
}
