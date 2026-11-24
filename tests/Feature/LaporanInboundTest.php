<?php

namespace Tests\Feature;

use App\Filament\Pages\LaporanInbound;
use App\Models\Cage;
use App\Models\Customer;
use App\Models\InboundOrder;
use App\Models\PalletType;
use App\Models\Product;
use App\Models\StockMovement;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Laporan Inbound -- bentuknya (satu baris = satu Inbound Order) sudah
 * dikonfirmasi pemilik proyek (2026-09-08, Review 3 P6, lihat komentar
 * lengkap di App\Filament\Pages\LaporanInbound).
 */
class LaporanInboundTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->actingAs(User::factory()->supervisor()->create());
    }

    protected function makeOrderWithCages(Customer $customer, int $cageCount, array $orderOverrides = []): InboundOrder
    {
        $order = InboundOrder::create(array_merge([
            'customer_id' => $customer->id,
            'tanggal' => now(),
        ], $orderOverrides));

        $product = Product::create(['customer_id' => $customer->id, 'kode' => 'SKU'.rand(100000, 999999), 'deskripsi' => 'Produk Uji', 'uom' => 'dus']);
        $pallet = PalletType::create(['nama' => 'Palet '.rand(100000, 999999), 'tare_kg' => 20]);

        for ($i = 0; $i < $cageCount; $i++) {
            Cage::create([
                'cage_id' => 'CG-'.rand(1000000, 9999999),
                'barcode' => 'CG-'.rand(1000000, 9999999),
                'inbound_id' => $order->id,
                'product_id' => $product->id,
                'customer_id' => $customer->id,
                'lot_no' => 'LOT-'.rand(100000, 999999),
                'jumlah_dus_awal' => 10,
                'jumlah_dus_sisa' => 10,
                'pallet_type_id' => $pallet->id,
                'gross_kg' => 120,
                'tare_kg' => 20,
                'net_kg' => 100,
                'status' => 'PENDING',
                'stock_status' => 'Normal',
                'tgl_masuk' => now(),
            ]);
        }

        return $order;
    }

    public function test_row_aggregates_cage_count_and_totals_correctly(): void
    {
        $customer = Customer::create(['kode' => 'CUST1', 'nama' => 'PT Uji']);
        $order = $this->makeOrderWithCages($customer, 3);

        Livewire::test(LaporanInbound::class)
            ->assertSuccessful()
            ->assertCanSeeTableRecords([$order]);

        $row = LaporanInbound::reportQuery()->find($order->id);

        $this->assertSame(3, $row->cages_count);
        $this->assertSame(30, (int) $row->total_dus);
        $this->assertEqualsWithDelta(300.0, (float) $row->total_berat, 0.01);
    }

    public function test_customer_filter_narrows_results(): void
    {
        $customerA = Customer::create(['kode' => 'CUSTA', 'nama' => 'PT A']);
        $customerB = Customer::create(['kode' => 'CUSTB', 'nama' => 'PT B']);

        $orderA = $this->makeOrderWithCages($customerA, 1);
        $orderB = $this->makeOrderWithCages($customerB, 1);

        Livewire::test(LaporanInbound::class)
            ->filterTable('customer', $customerA->id)
            ->assertCanSeeTableRecords([$orderA])
            ->assertCanNotSeeTableRecords([$orderB]);
    }

    public function test_inbound_weight_stays_original_after_partial_and_full_pick(): void
    {
        $customer = Customer::create(['kode' => 'HISTORY', 'nama' => 'PT Histori']);
        $order = $this->makeOrderWithCages($customer, 2);
        $cages = $order->cages;
        foreach ($cages as $cage) {
            StockMovement::create(['cage_id' => $cage->id, 'tipe' => 'IN', 'dus' => 10, 'net_kg' => 100, 'tanggal' => now()]);
        }
        $cages[0]->update(['net_kg' => 30, 'gross_kg' => 50, 'jumlah_dus_sisa' => 3, 'status' => 'PARTIAL']);
        $cages[1]->update(['net_kg' => 0, 'gross_kg' => 20, 'jumlah_dus_sisa' => 0, 'status' => 'OUT']);

        $this->assertSame(200.0, (float) LaporanInbound::reportQuery()->findOrFail($order->id)->total_berat);
        $this->assertSame(100.0, $cages[0]->inbound_net_kg);
        $this->assertSame(120.0, $cages[0]->inbound_gross_kg);
        Livewire::test(LaporanInbound::class)
            ->assertTableColumnStateSet('total_berat', 200, LaporanInbound::reportQuery()->findOrFail($order->id));
    }

    public function test_legacy_weight_without_in_is_reconstructed_per_cage_not_per_order(): void
    {
        $customer = Customer::create(['kode' => 'LEGACY', 'nama' => 'PT Lama']);
        $order = $this->makeOrderWithCages($customer, 2);
        [$withIn, $withoutIn] = $order->cages->all();
        StockMovement::create(['cage_id' => $withIn->id, 'tipe' => 'IN', 'dus' => 10, 'net_kg' => 100, 'tanggal' => now()]);
        StockMovement::create(['cage_id' => $withoutIn->id, 'tipe' => 'OUT', 'dus' => 7, 'net_kg' => 70, 'tanggal' => now()]);
        $withoutIn->update(['net_kg' => 30, 'jumlah_dus_sisa' => 3]);

        $this->assertSame(200.0, (float) LaporanInbound::reportQuery()->findOrFail($order->id)->total_berat);
        $this->assertSame(100.0, $withoutIn->inbound_net_kg);
        $this->assertSame(100.0, Cage::withInboundWeight()->findOrFail($withoutIn->id)->inbound_net_kg);
    }

    public function test_date_filter_narrows_results(): void
    {
        $customer = Customer::create(['kode' => 'CUST1', 'nama' => 'PT Uji']);
        $orderToday = $this->makeOrderWithCages($customer, 1, ['tanggal' => now()]);
        $orderOld = $this->makeOrderWithCages($customer, 1, ['tanggal' => now()->subDays(60)]);

        Livewire::test(LaporanInbound::class)
            ->filterTable('tanggal', ['dari' => now()->subDays(5)->toDateString()])
            ->assertCanSeeTableRecords([$orderToday])
            ->assertCanNotSeeTableRecords([$orderOld]);
    }

    /**
     * Review #1 3.1/3.3 (2026-08-31): kolom tanggal dulu tampil format
     * default Filament ("Aug 26, 2026", beda dari Invoice/Laporan Outbound/
     * PDF yang sudah pakai d/m/Y), dan kolom status tampil huruf kecil
     * mentah ("proses") tanpa formatStateUsing().
     */
    public function test_tanggal_and_status_columns_are_formatted_not_raw(): void
    {
        $customer = Customer::create(['kode' => 'CUST1', 'nama' => 'PT Uji']);
        $order = $this->makeOrderWithCages($customer, 1, [
            'tanggal' => '2026-08-26', 'status' => 'proses',
        ]);

        Livewire::test(LaporanInbound::class)
            ->assertTableColumnFormattedStateSet('tanggal', '26 Agt 2026', $order)
            ->assertTableColumnFormattedStateSet('status', 'Proses', $order);
    }

    public function test_export_pdf_action_returns_valid_pdf(): void
    {
        $customer = Customer::create(['kode' => 'CUST1', 'nama' => 'PT Uji']);
        $this->makeOrderWithCages($customer, 1);

        $response = Livewire::test(LaporanInbound::class)->callTableAction('exportPdf');

        $response->assertSuccessful();
    }

    public function test_export_excel_job_actually_completes(): void
    {
        config(['queue.default' => 'database']);

        $customer = Customer::create(['kode' => 'CUST1', 'nama' => 'PT Uji']);
        $this->makeOrderWithCages($customer, 1);

        Livewire::test(LaporanInbound::class)
            ->callTableAction('export', data: ['format' => 'xlsx'])
            ->assertHasNoTableActionErrors();

        // Retry-loop -- lihat komentar lengkap di Tests\TestCase::runQueueUntilExportCompletes().
        $export = $this->runQueueUntilExportCompletes();

        $this->assertNotNull($export?->completed_at);
        $this->assertSame($export->total_rows, $export->successful_rows);
        $this->assertDatabaseCount('failed_jobs', 0);
    }

    /**
     * Review 3 P6 (2026-09-08): halaman ini dulu tampil banner kuning
     * "DRAFT — belum dikonfirmasi ke pemilik proyek" yang literal menyebut
     * "prd.md" -- reviewer eksternal menandai ini risiko kalau kepakai demo
     * ke klien (mengakui bagian aplikasi belum final, di layar yang bisa
     * dilihat klien). Pemilik proyek sudah konfirmasi bentuk laporan ini
     * sudah pas -- banner dihapus permanen, test ini kunci supaya tidak
     * numpang balik lagi tanpa sengaja.
     */
    public function test_no_draft_banner_or_internal_doc_references_visible_to_user(): void
    {
        $customer = Customer::create(['kode' => 'CUST1', 'nama' => 'PT Uji']);
        $this->makeOrderWithCages($customer, 1);

        Livewire::test(LaporanInbound::class)
            ->assertSuccessful()
            ->assertDontSee('DRAFT')
            ->assertDontSee('belum dikonfirmasi')
            ->assertDontSee('prd.md');
    }
}
