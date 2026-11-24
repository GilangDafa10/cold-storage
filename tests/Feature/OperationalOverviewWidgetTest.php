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
use App\Models\StockMovement;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\TestCase;

class OperationalOverviewWidgetTest extends TestCase
{
    use RefreshDatabase;

    protected function makeCage(array $overrides = []): Cage
    {
        $customer = Customer::create(['kode' => 'C'.rand(100000, 999999), 'nama' => 'PT Uji '.Str::uuid()]);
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

        // Periode 'today' dipilih eksplisit -- widget ini sekarang ikut
        // filter periode Home (default 7 hari, lihat App\DashboardPeriod),
        // jadi skenario "hari ini" harus diminta, bukan diasumsikan.
        $component = Livewire::test(OperationalOverviewWidget::class, ['filters' => ['period' => 'today']])
            ->assertSuccessful();

        $stats = $component->instance()->computeStats();

        // 3 cage berstatus bukan OUT (2 default STORED + 1 expiry-3-hari + 1 expiry-30-hari, minus 1 OUT)
        $this->assertSame(3, $stats['cage_tersimpan']);
        // Cuma yang expiry 3 hari lagi masuk ambang (7 hari); yang 30 hari tidak.
        $this->assertSame(1, $stats['mendekati_expiry']);
        $this->assertSame(4, $stats['inbound']['current']);
        $this->assertSame(1, $stats['outbound']['current']);
        $this->assertSame(32, $stats['occupancy']['capacity']);
        $this->assertSame(9.4, $stats['okupansi_persen']);

        $html = $component->html();
        $this->assertStringContainsString('Cage tersimpan', $html);
        $this->assertStringNotContainsString('Mendekati expiry', $html);
        $this->assertStringContainsString('Inbound Hari Ini', $html);
        $this->assertStringContainsString('Outbound Hari Ini', $html);
        $this->assertStringContainsString('Kapasitas terpakai', $html);
        // Dua kartu berat (2026-09-04) -- berat masuk dari penimbangan
        // cage, berat keluar dari picks.
        $this->assertStringContainsString('Berat Masuk Hari Ini', $html);
        $this->assertStringContainsString('Berat Keluar Hari Ini', $html);
    }

    /**
     * Judul kartu yang angkanya berdimensi waktu harus IKUT periode
     * terpilih -- kalau tidak, user melihat "Inbound Hari Ini" padahal
     * angkanya sudah 30 hari (persis jenis salah baca yang bikin
     * dashboard tidak bisa dipercaya).
     */
    public function test_time_bound_card_titles_follow_the_selected_period(): void
    {
        $this->actingAs(User::factory()->supervisor()->create());

        $html = Livewire::test(OperationalOverviewWidget::class, ['filters' => ['period' => '30d']])->html();

        $this->assertStringContainsString('Inbound 30 Hari', $html);
        $this->assertStringContainsString('Outbound 30 Hari', $html);
        $this->assertStringContainsString('Berat Masuk 30 Hari', $html);
        $this->assertStringNotContainsString('Inbound Hari Ini', $html);

        // Kartu SNAPSHOT sebaliknya TIDAK boleh ikut berubah -- tidak ada
        // histori okupansi harian di skema, jadi "okupansi 30 hari" tidak
        // punya arti yang bisa dihitung jujur. Ditandai "Posisi saat ini"
        // di layar supaya bedanya terlihat user, bukan cuma di komentar.
        $this->assertStringContainsString('Lokasi terisi', $html);
        $this->assertStringContainsString('Cage tersimpan', $html);
        $this->assertStringContainsString('Posisi saat ini', $html);
    }

    public function test_weight_received_uses_history_and_expired_stock_is_separate_from_near_expiry(): void
    {
        $this->actingAs(User::factory()->supervisor()->create());
        $cage = $this->makeCage(['net_kg' => 30, 'expiry_date' => today()->subDay(), 'status' => 'PARTIAL']);
        StockMovement::create(['cage_id' => $cage->id, 'tipe' => 'IN', 'net_kg' => 250, 'dus' => 25, 'tanggal' => today()]);
        $stats = Livewire::test(OperationalOverviewWidget::class, ['filters' => ['period' => 'today']])->instance()->computeStats();

        $this->assertSame(250.0, $stats['berat_masuk']['current']);
        $this->assertSame(1, $stats['sudah_expired']);
        $this->assertSame(0, $stats['mendekati_expiry']);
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

        $customer = Customer::create(['kode' => 'CUST1', 'nama' => 'PT Uji '.Str::uuid()]);

        // Hari ini: 3 inbound order (vs 1 kemarin -- naik).
        InboundOrder::create(['customer_id' => $customer->id, 'tanggal' => now()]);
        InboundOrder::create(['customer_id' => $customer->id, 'tanggal' => now()]);
        InboundOrder::create(['customer_id' => $customer->id, 'tanggal' => now()]);
        InboundOrder::create(['customer_id' => $customer->id, 'tanggal' => now()->subDay()]);

        // Hari ini: 0 outbound order (vs 2 kemarin -- turun).
        OutboundOrder::create(['customer_id' => $customer->id, 'tanggal' => now()->subDay()]);
        OutboundOrder::create(['customer_id' => $customer->id, 'tanggal' => now()->subDay()]);

        // "Kemarin" cuma jadi pembanding kalau periodenya 'today' --
        // untuk periode lain pembandingnya rentang sepanjang periode itu
        // sendiri (dites terpisah di DashboardPeriodFilterTest).
        $component = Livewire::test(OperationalOverviewWidget::class, ['filters' => ['period' => 'today']])
            ->assertSuccessful();
        $stats = $component->instance()->computeStats();

        $this->assertSame(3, $stats['inbound']['current']);
        $this->assertSame(1, $stats['inbound']['previous']);
        $this->assertSame(0, $stats['outbound']['current']);
        $this->assertSame(2, $stats['outbound']['previous']);

        $html = $component->html();
        $dom = new \DOMDocument;
        @$dom->loadHTML('<?xml encoding="utf-8" ?>'.$html);
        $xpath = new \DOMXPath($dom);
        foreach (['+2', '-2'] as $delta) {
            $this->assertSame(1, $xpath->query("//span[contains(@class, 'fi-wi-stats-overview-stat-description') and normalize-space(.)='{$delta}']/preceding-sibling::*[1][local-name()='svg']")->length);
        }
        $this->assertStringNotContainsString('dari kemarin', $html);
        $this->assertSame(2, $xpath->query("//span[contains(@class, 'fi-wi-stats-overview-stat-description') and normalize-space(.)='0 kg']")->length);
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

        // Enam KPI; daftar expiry tersedia di Perlu Perhatian.
        $this->assertSame(6, substr_count($html, 'wms-stat-icon-badge'));
        $this->assertSame(6, substr_count($html, 'wms-stat-accent'));

        // Garis aksen "Cage tersimpan" (->color('primary')) --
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
