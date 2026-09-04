<?php

namespace Tests\Feature;

use App\CageStatus;
use App\Filament\Widgets\OutboundOverviewStatsWidget;
use App\Models\Cage;
use App\Models\Customer;
use App\Models\InboundOrder;
use App\Models\OutboundLine;
use App\Models\OutboundOrder;
use App\Models\PalletType;
use App\Models\Pick;
use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class OutboundOverviewStatsWidgetTest extends TestCase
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
            'status' => CageStatus::STORED,
            'stock_status' => 'Normal',
            'tgl_masuk' => now()->toDateString(),
        ];

        return Cage::create(array_merge($defaults, $overrides));
    }

    public function test_computes_period_counts_with_comparison_to_previous_period(): void
    {
        $this->actingAs(User::factory()->create());

        $customer = Customer::create(['kode' => 'CUST1', 'nama' => 'PT Uji']);
        $cage = $this->makeCage(['customer' => $customer]);
        $order = OutboundOrder::create(['customer_id' => $customer->id, 'tanggal' => now()]);
        $line = OutboundLine::create(['outbound_id' => $order->id, 'product_id' => $cage->product_id, 'qty_diminta' => 10, 'uom' => 'dus']);

        OutboundOrder::create(['customer_id' => $customer->id, 'tanggal' => now()]);

        // Hari ini: 1 pick selesai (picked_at hari ini), 1 pick pending.
        Pick::create(['outbound_id' => $order->id, 'outbound_line_id' => $line->id, 'cage_id' => $cage->id, 'dus_rencana' => 5, 'picked_at' => now(), 'net_kg_keluar' => 50]);
        Pick::create(['outbound_id' => $order->id, 'outbound_line_id' => $line->id, 'cage_id' => $cage->id, 'dus_rencana' => 3, 'picked_at' => null]);

        // Kemarin: 1 pick selesai -- jadi pembanding "kemarin" untuk
        // periode 'today', bukan hitungan hari ini.
        Pick::create(['outbound_id' => $order->id, 'outbound_line_id' => $line->id, 'cage_id' => $cage->id, 'dus_rencana' => 2, 'picked_at' => now()->subDay(), 'net_kg_keluar' => 20]);

        $stats = Livewire::test(OutboundOverviewStatsWidget::class, ['filters' => ['period' => 'today']])
            ->instance()->computeStats();

        $this->assertSame(2, $stats['outbound_order']['current']);
        $this->assertSame(1, $stats['picks_pending']);
        $this->assertSame(1, $stats['picks_completed']['current']);
        $this->assertSame(1, $stats['picks_completed']['previous']);
        $this->assertSame(50.0, $stats['berat_keluar']['current']);
        $this->assertSame(20.0, $stats['berat_keluar']['previous']);
    }

    public function test_time_bound_card_titles_follow_the_selected_period(): void
    {
        $this->actingAs(User::factory()->create());

        $html = Livewire::test(OutboundOverviewStatsWidget::class, ['filters' => ['period' => '30d']])->html();

        $this->assertStringContainsString('Outbound Order 30 Hari', $html);
        $this->assertStringContainsString('Pick Selesai 30 Hari', $html);
        $this->assertStringContainsString('Berat Keluar 30 Hari', $html);
        $this->assertStringNotContainsString('Outbound Order Hari Ini', $html);

        // Snapshot TIDAK ikut berubah judulnya.
        $this->assertStringContainsString('Pick Menunggu', $html);
    }

    public function test_hidden_from_roles_without_back_office_access(): void
    {
        $this->actingAs(User::factory()->gateSecurity()->create());

        $this->assertFalse(OutboundOverviewStatsWidget::canView());
    }

    public function test_computes_override_rate_pick_accuracy_and_average_gateout_duration_scoped_to_period(): void
    {
        $this->actingAs(User::factory()->create());

        $customer = Customer::create(['kode' => 'CUST1', 'nama' => 'PT Uji']);
        $cage = $this->makeCage(['customer' => $customer]);
        $order = OutboundOrder::create(['customer_id' => $customer->id, 'tanggal' => now()]);
        $line = OutboundLine::create(['outbound_id' => $order->id, 'product_id' => $cage->product_id, 'qty_diminta' => 10, 'uom' => 'dus']);

        // 4 pick hari ini, ditambah 3 lagi di bawah (2 discan + 1 gate-out)
        // = 7 pick hari ini, 1 di-override -- override rate 1/7.
        Pick::create(['outbound_id' => $order->id, 'outbound_line_id' => $line->id, 'cage_id' => $cage->id, 'dus_rencana' => 5, 'picked_at' => now(), 'alasan_override' => 'Cage FIFO rusak']);
        Pick::create(['outbound_id' => $order->id, 'outbound_line_id' => $line->id, 'cage_id' => $cage->id, 'dus_rencana' => 3, 'picked_at' => now()]);
        Pick::create(['outbound_id' => $order->id, 'outbound_line_id' => $line->id, 'cage_id' => $cage->id, 'dus_rencana' => 2, 'picked_at' => now()]);
        Pick::create(['outbound_id' => $order->id, 'outbound_line_id' => $line->id, 'cage_id' => $cage->id, 'dus_rencana' => 1, 'picked_at' => now()]);

        // 2 pick hari ini sudah discan: 1 tepat (dus_aktual = dus_rencana), 1 tidak -- akurasi 50%.
        Pick::create(['outbound_id' => $order->id, 'outbound_line_id' => $line->id, 'cage_id' => $cage->id, 'dus_rencana' => 5, 'dus_aktual' => 5, 'picked_at' => now()]);
        Pick::create(['outbound_id' => $order->id, 'outbound_line_id' => $line->id, 'cage_id' => $cage->id, 'dus_rencana' => 5, 'dus_aktual' => 4, 'picked_at' => now()]);

        // 1 pick hari ini lengkap picked_at -> gateout_at, 30 menit -- rata-rata harus 30.
        Pick::create([
            'outbound_id' => $order->id, 'outbound_line_id' => $line->id, 'cage_id' => $cage->id, 'dus_rencana' => 5,
            'picked_at' => now()->subMinutes(30), 'gateout_at' => now(),
        ]);

        // Pick KEMARIN, di luar periode 'today' -- tidak boleh ikut kehitung sama sekali.
        Pick::create(['outbound_id' => $order->id, 'outbound_line_id' => $line->id, 'cage_id' => $cage->id, 'dus_rencana' => 9, 'picked_at' => now()->subDay(), 'alasan_override' => 'lain hari']);

        $stats = Livewire::test(OutboundOverviewStatsWidget::class, ['filters' => ['period' => 'today']])
            ->instance()->computeStats();

        $this->assertSame(14.3, $stats['override_rate_persen']); // 1 dari 7 pick hari ini (4 + 2 discan + 1 gate-out)
        $this->assertSame(50.0, $stats['akurasi_pick_persen']); // 1 dari 2 yang sudah discan
        $this->assertSame(30.0, $stats['avg_pick_ke_gateout_menit']);
    }

    public function test_pick_accuracy_and_gateout_duration_are_null_when_no_data_yet(): void
    {
        $this->actingAs(User::factory()->create());

        $stats = Livewire::test(OutboundOverviewStatsWidget::class)->instance()->computeStats();

        $this->assertSame(0.0, $stats['override_rate_persen']);
        $this->assertNull($stats['akurasi_pick_persen']);
        $this->assertNull($stats['avg_pick_ke_gateout_menit']);
    }
}
