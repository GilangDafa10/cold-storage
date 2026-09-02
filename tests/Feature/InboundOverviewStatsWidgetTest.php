<?php

namespace Tests\Feature;

use App\CageStatus;
use App\Filament\Widgets\InboundOverviewStatsWidget;
use App\Models\Cage;
use App\Models\Customer;
use App\Models\InboundOrder;
use App\Models\PalletType;
use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class InboundOverviewStatsWidgetTest extends TestCase
{
    use RefreshDatabase;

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
            'status' => CageStatus::PENDING,
            'stock_status' => 'Normal',
            'tgl_masuk' => now()->toDateString(),
        ];

        return Cage::create(array_merge($defaults, $overrides));
    }

    public function test_computes_today_counts_and_seven_day_trends(): void
    {
        $this->actingAs(User::factory()->create());

        $customer = Customer::create(['kode' => 'CUST1', 'nama' => 'PT Uji']);
        $product = Product::create(['customer_id' => $customer->id, 'kode' => 'SKU1', 'deskripsi' => 'Produk Uji', 'uom' => 'dus']);

        // Hari ini: 2 inbound order, 3 cage dibuat (semua nunjuk ke
        // salah satu dari 2 order ini -- inbound_id tidak perlu unik
        // per cage, jadi aman dipakai bareng).
        $orderToday = InboundOrder::create(['customer_id' => $customer->id, 'tanggal' => now()]);
        InboundOrder::create(['customer_id' => $customer->id, 'tanggal' => now()]);
        $this->makeCage(['customer' => $customer, 'product' => $product, 'inboundOrder' => $orderToday, 'status' => CageStatus::PENDING]);
        $this->makeCage(['customer' => $customer, 'product' => $product, 'inboundOrder' => $orderToday, 'status' => CageStatus::PENDING]);
        $this->makeCage(['customer' => $customer, 'product' => $product, 'inboundOrder' => $orderToday, 'status' => CageStatus::STORED]);

        // Kemarin: 1 inbound order, 1 cage dibuat -- harus masuk trend
        // tapi bukan hitungan "hari ini".
        $orderYesterday = InboundOrder::create(['customer_id' => $customer->id, 'tanggal' => now()->subDay()]);
        $this->makeCage(['customer' => $customer, 'product' => $product, 'inboundOrder' => $orderYesterday, 'status' => CageStatus::STORED, 'tgl_masuk' => now()->subDay()->toDateString()]);

        $stats = Livewire::test(InboundOverviewStatsWidget::class)->instance()->computeStats();

        $this->assertSame(2, $stats['inbound_order_hari_ini']);
        $this->assertSame(3, $stats['cage_dibuat_hari_ini']); // 2 hari ini + cage STORED yang dibuat hari ini juga
        $this->assertSame(2, $stats['cage_menunggu_putaway']); // 2 PENDING (STORED tidak dihitung)

        // Trend 7 hari: kronologis, elemen terakhir = hari ini.
        $this->assertCount(7, $stats['inbound_order_trend']);
        $this->assertSame(2, end($stats['inbound_order_trend']));
        $this->assertCount(7, $stats['cage_dibuat_trend']);
        $this->assertSame(3, end($stats['cage_dibuat_trend']));

        $this->assertGreaterThan(0, $stats['berat_bersih_hari_ini']);
    }

    public function test_hidden_from_roles_without_back_office_access(): void
    {
        $this->actingAs(User::factory()->forkliftDriver()->create());

        $this->assertFalse(InboundOverviewStatsWidget::canView());
    }

    public function test_data_kurang_lengkap_counts_only_active_orders_missing_container_or_asn(): void
    {
        $this->actingAs(User::factory()->create());

        $customer = Customer::create(['kode' => 'CUST1', 'nama' => 'PT Uji']);

        // Aktif (belum selesai), container_no kosong -- dihitung.
        InboundOrder::create(['customer_id' => $customer->id, 'tanggal' => now(), 'status' => 'proses', 'asn_no' => 'ASN-1']);
        // Aktif, asn_no kosong -- dihitung.
        InboundOrder::create(['customer_id' => $customer->id, 'tanggal' => now(), 'status' => 'draft', 'container_no' => 'CONT-1']);
        // Aktif tapi lengkap -- TIDAK dihitung.
        InboundOrder::create(['customer_id' => $customer->id, 'tanggal' => now(), 'status' => 'proses', 'container_no' => 'CONT-2', 'asn_no' => 'ASN-2']);
        // Sudah selesai & tidak lengkap -- TIDAK dihitung (sudah kelar,
        // tidak perlu ditindaklanjuti lagi).
        InboundOrder::create(['customer_id' => $customer->id, 'tanggal' => now(), 'status' => 'selesai']);

        $stats = Livewire::test(InboundOverviewStatsWidget::class)->instance()->computeStats();

        $this->assertSame(2, $stats['data_kurang_lengkap']);
    }
}
