<?php

namespace Tests\Feature;

use App\Filament\Widgets\OperationalOverviewWidget;
use App\Models\Cage;
use App\Models\Customer;
use App\Models\InboundOrder;
use App\Models\Location;
use App\Models\OutboundOrder;
use App\Models\PalletType;
use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class OperationalOverviewWidgetTest extends TestCase
{
    use RefreshDatabase;

    protected function makeCage(array $overrides = []): Cage
    {
        $customer = Customer::create(['kode' => 'C'.rand(100000, 999999), 'nama' => 'PT Uji']);
        $product = Product::create(['customer_id' => $customer->id, 'kode' => 'SKU1', 'deskripsi' => 'Produk Uji', 'uom' => 'dus']);
        $pallet = PalletType::create(['nama' => 'Palet '.rand(100000, 999999), 'tare_kg' => 20]);
        $order = InboundOrder::create(['customer_id' => $customer->id, 'tanggal' => now()]);
        $location = Location::create(['kode' => 'LOC-'.rand(100000, 999999), 'chamber' => 'A']);

        return Cage::create(array_merge([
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
            'location_id' => $location->id,
            'status' => 'STORED',
            'stock_status' => 'Normal',
            'tgl_masuk' => now(),
        ], $overrides));
    }

    public function test_stats_reflect_real_counts(): void
    {
        $this->actingAs(User::factory()->supervisor()->create());

        // 1 cage tersimpan biasa, dihitung.
        $this->makeCage();
        // 1 cage OUT, TIDAK boleh dihitung sebagai "tersimpan".
        $this->makeCage(['status' => 'OUT']);
        // 1 cage mendekati expiry (3 hari lagi, dalam ambang 7 hari).
        $this->makeCage(['expiry_date' => now()->addDays(3)]);
        // 1 cage expiry jauh (30 hari), TIDAK boleh masuk hitungan mendekati expiry.
        $this->makeCage(['expiry_date' => now()->addDays(30)]);

        // makeCage() di atas sudah membuat 4 InboundOrder sendiri (semua tanggal=now()).
        InboundOrder::create(['customer_id' => Customer::first()->id, 'tanggal' => now()->subDay()]);

        OutboundOrder::create(['customer_id' => Customer::first()->id, 'tanggal' => now()]);

        $component = Livewire::test(OperationalOverviewWidget::class)->assertSuccessful();

        $stats = $component->instance()->computeStats();

        // 3 cage berstatus bukan OUT (2 default STORED + 1 expiry-3-hari + 1 expiry-30-hari, minus 1 OUT)
        $this->assertSame(3, $stats['cage_tersimpan']);
        // Cuma yang expiry 3 hari lagi masuk ambang (7 hari); yang 30 hari tidak.
        $this->assertSame(1, $stats['mendekati_expiry']);
        $this->assertSame(4, $stats['inbound_hari_ini']);
        $this->assertSame(1, $stats['outbound_hari_ini']);
        $this->assertIsFloat($stats['okupansi_persen']);

        $html = $component->html();
        $this->assertStringContainsString('Total Cage Tersimpan', $html);
        $this->assertStringContainsString('Stock Mendekati Expiry', $html);
        $this->assertStringContainsString('Inbound Hari Ini', $html);
        $this->assertStringContainsString('Outbound Hari Ini', $html);
        $this->assertStringContainsString('Okupansi Keseluruhan', $html);
    }

    public function test_hidden_from_forklift_driver_and_gate_security(): void
    {
        $this->assertFalse(
            $this->actingAsAndCheck(User::factory()->forkliftDriver()->create())
        );

        $this->assertFalse(
            $this->actingAsAndCheck(User::factory()->gateSecurity()->create())
        );
    }

    public function test_visible_to_admin_and_supervisor(): void
    {
        $this->assertTrue($this->actingAsAndCheck(User::factory()->admin()->create()));
        $this->assertTrue($this->actingAsAndCheck(User::factory()->supervisor()->create()));
    }

    protected function actingAsAndCheck(User $user): bool
    {
        $this->actingAs($user);

        return OperationalOverviewWidget::canView();
    }

    public function test_inbound_and_outbound_deltas_compare_against_yesterday(): void
    {
        $this->actingAs(User::factory()->supervisor()->create());

        $customer = Customer::create(['kode' => 'CUST1', 'nama' => 'PT Uji']);

        // Hari ini: 3 inbound order (vs 1 kemarin -- naik).
        InboundOrder::create(['customer_id' => $customer->id, 'tanggal' => now()]);
        InboundOrder::create(['customer_id' => $customer->id, 'tanggal' => now()]);
        InboundOrder::create(['customer_id' => $customer->id, 'tanggal' => now()]);
        InboundOrder::create(['customer_id' => $customer->id, 'tanggal' => now()->subDay()]);

        // Hari ini: 0 outbound order (vs 2 kemarin -- turun).
        OutboundOrder::create(['customer_id' => $customer->id, 'tanggal' => now()->subDay()]);
        OutboundOrder::create(['customer_id' => $customer->id, 'tanggal' => now()->subDay()]);

        $component = Livewire::test(OperationalOverviewWidget::class)->assertSuccessful();
        $stats = $component->instance()->computeStats();

        $this->assertSame(3, $stats['inbound_hari_ini']);
        $this->assertSame(1, $stats['inbound_kemarin']);
        $this->assertSame(0, $stats['outbound_hari_ini']);
        $this->assertSame(2, $stats['outbound_kemarin']);

        $html = $component->html();
        $this->assertStringContainsString('+2 dari kemarin', $html);
        $this->assertStringContainsString('-2 dari kemarin', $html);
    }

    /**
     * "Home dibagusin lagi" (2026-09-03) -- setiap Stat sekarang dikasih
     * ->icon() + badge kotak berwarna + garis aksen atas (lihat
     * resources/views/vendor/filament-widgets/stats-overview-widget/
     * stat.blade.php). Regression test untuk bug nyata yang ketemu saat
     * verifikasi manual: shade yang di-request lewat
     * get_color_css_variables() sempat TIDAK COCOK dengan shade yang
     * dipakai di background-color (--c-500 dipakai tapi cuma [400, 600]
     * yang di-request) -- var() ke custom property yang tidak pernah
     * ke-define itu SILENT (browser jatuh ke nilai awal, bukan error
     * yang kelihatan), jadi garis aksennya transparent tanpa ada tanda
     * apa pun sampai HTML-nya benar-benar dibaca satu-satu. Assert di
     * bawah memastikan variable yang di-DEKLARASIKAN dan yang DIPAKAI
     * benar-benar shade yang sama, bukan cuma "ada style attribute-nya".
     */
    public function test_stat_cards_have_icon_badges_and_matching_accent_color_variables(): void
    {
        $this->actingAs(User::factory()->supervisor()->create());

        $html = Livewire::test(OperationalOverviewWidget::class)->html();

        // 5 stat, semuanya sekarang punya icon (badge kotak berwarna).
        $this->assertSame(5, substr_count($html, 'wms-stat-icon-badge'));
        $this->assertSame(5, substr_count($html, 'wms-stat-accent'));

        // Garis aksen "Total Cage Tersimpan" (->color('primary')) --
        // variable yang DIDEKLARASIKAN (--c-500:var(--primary-500))
        // harus benar-benar dipakai di background-color yang sama
        // (rgb(var(--c-500))), bukan shade lain yang tidak pernah
        // dideklarasikan.
        $this->assertMatchesRegularExpression(
            '/--c-500:var\(--primary-500\);\s*background-color:\s*rgb\(var\(--c-500\)\);/',
            $html,
        );

        // Badge ikon (bg-100 + icon-600) -- sama-sama harus konsisten
        // antara yang dideklarasikan & yang dipakai.
        $this->assertMatchesRegularExpression(
            '/--c-100:var\(--primary-100\);--c-600:var\(--primary-600\);\s*background-color:\s*rgb\(var\(--c-100\)\);/',
            $html,
        );
    }
}
