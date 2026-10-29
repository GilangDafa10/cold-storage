<?php

namespace Tests\Feature;

use App\Filament\Pages\LaporanAgingStock;
use App\Filament\Pages\LaporanInbound;
use App\Filament\Pages\LaporanJatuhTempoPeriode;
use App\Filament\Pages\LaporanMovementLog;
use App\Filament\Pages\LaporanOkupansi;
use App\Filament\Pages\LaporanOutbound;
use App\Filament\Pages\LaporanStockByLocation;
use App\Filament\Pages\LogAktivitas;
use App\Filament\Pages\Pengaturan;
use App\Filament\Pages\Penimbangan;
use App\Filament\Resources\InboundOrderResource;
use App\Models\Customer;
use App\Models\OutboundOrder;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Review #1 3.6 (2026-09-02): URL Inggris, teks layar Indonesia (lihat
 * komentar di routes/web.php & masing-masing $slug di app/Filament/Pages/*).
 * Test ini pastikan: (1) URL BARU (slug Inggris) benar-benar jalan,
 * (2) URL LAMA (slug Indonesia) redirect ke yang baru, bukan 404 mentah.
 */
class Section3UrlConsistencyTest extends TestCase
{
    use RefreshDatabase;

    /** @return array<string, array{0: class-string, 1: string, 2: string}> */
    public static function pageSlugProvider(): array
    {
        return [
            'LaporanAgingStock' => [LaporanAgingStock::class, 'laporan-aging-stock', 'aging-stock-report'],
            'LaporanInbound' => [LaporanInbound::class, 'laporan-inbound', 'inbound-report'],
            'LaporanMovementLog' => [LaporanMovementLog::class, 'laporan-movement-log', 'movement-log'],
            'LaporanOkupansi' => [LaporanOkupansi::class, 'laporan-okupansi', 'occupancy-report'],
            'LaporanOutbound' => [LaporanOutbound::class, 'laporan-outbound', 'outbound-report'],
            'LaporanStockByLocation' => [LaporanStockByLocation::class, 'laporan-stock-by-location', 'stock-by-location-report'],
            'LaporanJatuhTempoPeriode' => [LaporanJatuhTempoPeriode::class, 'laporan-jatuh-tempo-periode', 'billing-period-due'],
            'Pengaturan' => [Pengaturan::class, 'pengaturan', 'settings'],
            'LogAktivitas' => [LogAktivitas::class, 'log-aktivitas', 'activity-log'],
        ];
    }

    public function test_old_and_canonical_weighing_urls_redirect_to_inbound_workspace(): void
    {
        $this->actingAs(User::factory()->supervisor()->create());

        $this->assertSame('weighing', Penimbangan::getSlug());
        $this->get(Penimbangan::getUrl())
            ->assertRedirect(InboundOrderResource::getUrl('index'));
        $this->get('cold-storage/admin/penimbangan')
            ->assertRedirect('cold-storage/admin/inbound-orders');
    }

    #[DataProvider('pageSlugProvider')]
    public function test_page_slug_is_english_and_old_indonesian_slug_redirects(string $pageClass, string $oldSlug, string $newSlug): void
    {
        $this->actingAs(User::factory()->supervisor()->create());

        // Slug baru dipakai class-nya sendiri sekarang.
        $this->assertSame($newSlug, $pageClass::getSlug());

        // URL baru beneran jalan.
        $this->get($pageClass::getUrl())->assertOk();

        // URL lama (Indonesia) redirect ke URL baru, bukan 404.
        $this->get("cold-storage/admin/{$oldSlug}")
            ->assertRedirect("cold-storage/admin/{$newSlug}");
    }

    public function test_outbound_delivery_note_route_is_english_and_old_url_redirects(): void
    {
        $this->actingAs(User::factory()->create());

        $customer = Customer::create(['kode' => 'CUST1', 'nama' => 'PT Uji']);
        $order = OutboundOrder::create(['customer_id' => $customer->id, 'tanggal' => now(), 'status' => 'draft']);

        $this->get(route('outbound-orders.delivery-note', $order))->assertOk();

        $this->get("/outbound-orders/{$order->id}/surat-jalan")
            ->assertRedirect(route('outbound-orders.delivery-note', $order));
    }

    /** @return array<string, array{0: string, 1: string}> */
    public static function removedPageRedirectProvider(): array
    {
        return [
            'cetak-label-cage (Indonesia)' => ['cetak-label-cage', 'cages'],
            'cage-labels (Inggris)' => ['cage-labels', 'cages'],
            'laporan-overview (Indonesia)' => ['laporan-overview', 'stock-by-location-report'],
            'reports-overview (Inggris)' => ['reports-overview', 'stock-by-location-report'],
        ];
    }

    /**
     * Review 2 Y13 (2026-09-07): beda dari test slug di atas (rename,
     * tujuan tetap ada) -- 4 halaman ini DIHAPUS TOTAL, jadi bookmark
     * lama diarahkan ke halaman PENGGANTI (Cetak Label Cage -> Daftar
     * Cage, Laporan Overview -> pintu masuk baru grup Laporan), bukan
     * 404 mentah.
     */
    #[DataProvider('removedPageRedirectProvider')]
    public function test_removed_page_old_url_redirects_to_its_replacement(string $oldSlug, string $replacementSlug): void
    {
        $this->actingAs(User::factory()->supervisor()->create());

        $this->get("cold-storage/admin/{$oldSlug}")
            ->assertRedirect("cold-storage/admin/{$replacementSlug}");
    }

    /** @return array<int, array{0: string}> */
    public static function removedOverviewPageProvider(): array
    {
        return [
            ['inbound-overview'], ['putaway-overview'], ['outbound-overview'],
            ['invoicing-overview'], ['master-data-overview'],
        ];
    }

    /**
     * 5 halaman Overview lain (bukan Laporan) tidak punya "pengganti"
     * satu-ke-satu yang jelas -- diarahkan ke Home saja, bukan 404.
     */
    #[DataProvider('removedOverviewPageProvider')]
    public function test_removed_overview_page_old_url_redirects_to_home(string $oldSlug): void
    {
        $this->actingAs(User::factory()->supervisor()->create());

        $this->get("cold-storage/admin/{$oldSlug}")
            ->assertRedirect('cold-storage/admin/home');
    }
}
