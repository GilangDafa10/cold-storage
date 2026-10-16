<?php

namespace Tests\Feature;

use App\Filament\Widgets\StockByCustomerWidget;
use App\Models\Cage;
use App\Models\Customer;
use App\Models\InboundOrder;
use App\Models\Location;
use App\Models\PalletType;
use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class StockByCustomerWidgetTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->actingAs(User::factory()->supervisor()->create());
    }

    public function test_aggregate_row_opens_read_only_drawer(): void
    {
        $customer = Customer::create(['kode' => 'DRAWER', 'nama' => 'Pelanggan Drawer']);
        $this->makeCage($customer, 100);
        Livewire::test(StockByCustomerWidget::class)->mountTableAction('recordDetails', $customer)
            ->assertTableActionMounted('recordDetails')->assertSee('Pelanggan Drawer');
    }

    protected function makeCage(Customer $customer, float $netKg, string $status = 'STORED'): Cage
    {
        $product = Product::create(['customer_id' => $customer->id, 'kode' => 'SKU'.rand(100000, 999999), 'deskripsi' => 'Produk Uji', 'uom' => 'dus']);
        $pallet = PalletType::create(['nama' => 'Palet '.rand(100000, 999999), 'tare_kg' => 20]);
        $order = InboundOrder::create(['customer_id' => $customer->id, 'tanggal' => now()]);
        $location = Location::create(['kode' => 'LOC-'.rand(100000, 999999), 'chamber' => 'A']);

        return Cage::create([
            'cage_id' => 'CG-'.rand(1000000, 9999999),
            'barcode' => 'CG-'.rand(1000000, 9999999),
            'inbound_id' => $order->id,
            'product_id' => $product->id,
            'customer_id' => $customer->id,
            'lot_no' => 'LOT-'.rand(100000, 999999),
            'jumlah_dus_awal' => 10,
            'jumlah_dus_sisa' => 10,
            'pallet_type_id' => $pallet->id,
            'gross_kg' => $netKg + 20,
            'tare_kg' => 20,
            'net_kg' => $netKg,
            'location_id' => $location->id,
            'status' => $status,
            'stock_status' => 'Normal',
            'tgl_masuk' => now(),
        ]);
    }

    public function test_sums_net_weight_per_customer_excluding_out_cages(): void
    {
        $customerA = Customer::create(['kode' => 'CUSTA', 'nama' => 'PT Customer A']);
        $customerB = Customer::create(['kode' => 'CUSTB', 'nama' => 'PT Customer B']);

        $this->makeCage($customerA, 100);
        $this->makeCage($customerA, 50, 'PARTIAL');
        $this->makeCage($customerA, 999, 'OUT'); // tidak boleh ikut kehitung

        $this->makeCage($customerB, 200);

        Livewire::test(StockByCustomerWidget::class)
            ->assertCanSeeTableRecords([$customerA, $customerB])
            ->assertSuccessful();

        $this->assertSame(2, $customerA->cages()->whereIn('status', ['STORED', 'PARTIAL', 'PICKED'])->count());
        $this->assertEqualsWithDelta(150.0, (float) $customerA->cages()->whereIn('status', ['STORED', 'PARTIAL', 'PICKED'])->sum('net_kg'), 0.01);
    }

    public function test_customer_with_only_out_cages_is_excluded(): void
    {
        $customer = Customer::create(['kode' => 'ALLOUT', 'nama' => 'PT Sudah Keluar Semua']);
        $this->makeCage($customer, 100, 'OUT');

        Livewire::test(StockByCustomerWidget::class)
            ->assertCanNotSeeTableRecords([$customer]);
    }

    /**
     * Review 3 S8 (2026-09-08): reviewer timbang cage baru (PENDING --
     * sudah ditimbang, fisik sudah di gudang, tapi belum discan-putaway
     * ke rak) dan ketemu widget ini tidak ikut menghitungnya, bertanya
     * "stok di rak atau stok di gudang?". Definisi (STORED/PARTIAL/PICKED,
     * SAMA dengan LaporanStockByLocation) SENGAJA dipertahankan supaya
     * konsisten dengan laporan detailnya -- yang diperbaiki cuma judul +
     * deskripsi widget, dibuat eksplisit "di Rak" supaya tidak ambigu.
     */
    public function test_pending_cage_still_excluded_and_scope_is_explicit_in_heading(): void
    {
        $customer = Customer::create(['kode' => 'CUSTP', 'nama' => 'PT Menunggu Putaway']);
        $this->makeCage($customer, 195.5, 'PENDING');

        Livewire::test(StockByCustomerWidget::class)
            ->assertCanNotSeeTableRecords([$customer])
            ->assertSee('Total Berat di Rak per Pelanggan')
            ->assertDontSee('Menunggu Peletakan belum termasuk');
    }

    /**
     * N+1 fix (2026-09-08): dulu tiap baris customer jalanin 2 query
     * terpisah sendiri (jml_cage & total_berat lewat ->state() closure),
     * jadi 1 + 2N query -- makin banyak customer, makin banyak query.
     * Sekarang pakai withCount()/withSum() (subquery di query utama), jadi
     * jumlah query FLAT tidak peduli berapa banyak customer-nya. Dites
     * dengan bandingkan jumlah query 2 customer vs 6 customer -- kalau
     * N+1 balik lagi, jumlah query akan naik seiring jumlah customer dan
     * assertion ini gagal.
     */
    public function test_query_count_does_not_scale_with_number_of_customers(): void
    {
        $customerA = Customer::create(['kode' => 'CUSTA', 'nama' => 'PT Customer A']);
        $customerB = Customer::create(['kode' => 'CUSTB', 'nama' => 'PT Customer B']);
        $this->makeCage($customerA, 100);
        $this->makeCage($customerB, 200);

        \DB::enableQueryLog();
        Livewire::test(StockByCustomerWidget::class)->assertSuccessful();
        $queryCountWithTwoCustomers = count(\DB::getQueryLog());
        \DB::disableQueryLog();
        \DB::flushQueryLog();

        foreach (range(1, 4) as $i) {
            $this->makeCage(Customer::create(['kode' => "EXTRA{$i}", 'nama' => "PT Extra {$i}"]), 50);
        }

        \DB::enableQueryLog();
        Livewire::test(StockByCustomerWidget::class)->assertSuccessful();
        $queryCountWithSixCustomers = count(\DB::getQueryLog());
        \DB::disableQueryLog();

        $this->assertSame(
            $queryCountWithTwoCustomers,
            $queryCountWithSixCustomers,
            'Jumlah query widget ini naik seiring jumlah customer -- N+1 balik lagi (withCount()/withSum() di StockByCustomerWidget::table() kemungkinan diganti balik ke ->state() per-baris).'
        );
    }
}
