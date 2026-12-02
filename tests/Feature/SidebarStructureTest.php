<?php

namespace Tests\Feature;

use App\Filament\Pages\InboundData;
use App\Filament\Pages\LaporanAgingStock;
use App\Filament\Pages\LaporanInbound;
use App\Filament\Pages\LaporanJatuhTempoPeriode;
use App\Filament\Pages\LaporanMovementLog;
use App\Filament\Pages\LaporanOkupansi;
use App\Filament\Pages\LaporanOutbound;
use App\Filament\Pages\LaporanPiutang;
use App\Filament\Pages\MoveCage;
use App\Filament\Pages\OutboundCepat;
use App\Filament\Pages\OutboundData;
use App\Filament\Pages\OutboundWork;
use App\Filament\Pages\PickList;
use App\Filament\Pages\RoomMap;
use App\Filament\Pages\ScanPutaway;
use App\Filament\Pages\WarehouseStock;
use App\Filament\Resources\CageResource\Pages\ListCages;
use App\Filament\Resources\InboundOrderResource\Pages\ListInboundOrders;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Collection;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Review 2 Y13 (2026-09-07): rombak sidebar dari 32 jadi 18 menu, sesuai
 * `Review-2-Cold-Storage.pdf` §Y13 & mockup `sidebar-usulan.html` yang
 * dikirim pemilik proyek. Tiga pola perubahan (lihat detail per item di
 * PROGRESS.md):
 *   1. 6 halaman "Overview" (Inbound/Putaway/Outbound/Invoicing/Master
 *      Data/Laporan) DIHAPUS -- tidak ada di 18 layar spec, isinya cuma
 *      kartu link ke menu yang sudah kelihatan di sidebar saat itu juga.
 *      Chart barunya (dari commit 00887d4, 2026-09-04) dipindah ke Home
 *      supaya tidak hilang -- lihat AdminDashboardWidgetsTest.
 *   2. "Cetak Label Cage" digabung ke "Daftar Cage" (fungsinya sudah
 *      dobel persis) -- "Pick List" jadi row action Outbound Order
 *      (fungsinya sudah ada, cuma disembunyikan dari sidebar).
 *   3. 6 halaman Laporan -> 1 menu "Laporan" (tab). Invoice + Jatuh Tempo
 *      Periode -> 1 menu "Invoice" (tab). Halaman/class/route ASLI tidak
 *      dihapus/digabung secara teknis (nol risiko ke logic yang sudah
 *      teruji) -- cuma disembunyikan dari sidebar (shouldRegisterNavigation()
 *      => false) dan dihubungkan lewat tab bar (x-laporan-tabs /
 *      x-invoicing-tabs).
 *
 * Test ini mengunci struktur AKHIR (semula 18 menu, per grup) supaya tidak
 * kebobol lagi kalau ada yang tanpa sadar menambah menu baru tanpa
 * mempertimbangkan batas ini.
 *
 * Revisi P0 Item 4 (2026-09-22): "Jenis Tarif" ditambah jadi menu ke-19 --
 * pengecualian yang DISENGAJA (bukan menu tanpa sadar seperti yang test ini
 * dirancang mencegah), lihat harmonic-sprouting-ember.md.
 *
 * Revisi P0 Item 1 (2026-09-22): "Cage Asset" ditambah jadi menu ke-20 --
 * juga DISENGAJA, lihat harmonic-sprouting-ember.md.
 *
 * Epic 1 (2026-10-13): Penimbangan digabung ke workspace Inbound Order.
 * Revisi layout Inbound (2026-10-13): tiga pintu masuk Inbound kemudian
 * digabung lagi menjadi satu item sidebar dengan tiga tab internal,
 * sehingga total menu menjadi 17 tanpa mengurangi kapabilitas.
 */
class SidebarStructureTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Revisi P0 Item 4 (2026-09-22): "Jenis Tarif" (PricingTypeResource)
     * jadi menu ke-19 -- layar BARU di luar 18 layar asli prd.md §8,
     * disengaja: Master Pricing Type wajib jadi CRUD admin sendiri (bukan
     * enum tetap lagi), lihat harmonic-sprouting-ember.md.
     *
     * Revisi P0 Item 1 (2026-09-22): "Cage Asset" (CageAssetResource) jadi
     * menu ke-20 -- juga disengaja, Master Data baru untuk identitas cage
     * permanen (didaftarkan sekali, dipakai ulang lintas banyak siklus
     * inbound, bukan digenerate ulang tiap inbound lagi).
     */
    public function test_sidebar_has_exactly_17_menu_items_total(): void
    {
        $this->actingAs(User::factory()->supervisor()->create());

        $groups = collect(filament()->getNavigation());

        $total = $groups->sum(fn ($g) => count($g->getItems()));

        $this->assertSame(17, $total, 'Outbound Cepat memiliki menu sidebar tersendiri.');
    }

    public function test_quick_menu_is_available_only_to_active_back_office_users(): void
    {
        foreach (\App\UserRole::cases() as $role) {
            $this->actingAs(User::factory()->create(['role' => $role]));
            $this->assertSame($role->canAccessBackOffice(), OutboundCepat::canAccess());
            $this->app->forgetInstance(\Filament\Navigation\NavigationManager::class);
            $quick = collect(filament()->getNavigation())
                ->first(fn ($group) => $group->getLabel() === 'Outbound Cepat');
            $this->assertSame($role->canAccessBackOffice(), $quick !== null);
        }
        $this->actingAs(User::factory()->supervisor()->create(['is_active' => false]));
        $this->assertFalse(OutboundCepat::canAccess());
    }

    public function test_outbound_tabs_no_longer_include_quick_outbound(): void
    {
        $this->actingAs(User::factory()->supervisor()->create());
        $tabs = view('components.outbound-tabs', ['active' => 'work'])->render();
        $this->assertStringNotContainsString(OutboundCepat::getUrl(), $tabs);
        $this->assertStringContainsString('Daftar Transaksi', $tabs);
    }

    /** @return array<string, array{0: ?string, 1: array<int, string>}> */
    public static function groupProvider(): array
    {
        return [
            'ungrouped (Home)' => [null, ['Home']],
            'Inbound' => ['Inbound', ['Inbound']],
            'Warehouse' => ['Warehouse', ['Warehouse']],
            'Outbound' => ['Outbound', ['Outbound']],
            'Outbound Cepat' => ['Outbound Cepat', ['Outbound Cepat']],
            'Laporan' => ['Laporan', ['Laporan']],
            'Invoicing' => ['Invoicing', ['Invoice']],
            'Master Data' => ['Master Data', ['Pelanggan', 'Lokasi', 'Jenis Palet', 'Produk', 'Tarif', 'Jenis Tarif', 'Cage Asset']],
            // Review 3 S13 (2026-09-08): label menu "Identitas Perusahaan"
            // diganti "Pengaturan" -- isi halamannya 3 seksi, bukan cuma
            // identitas, lihat komentar lengkap di App\Filament\Pages\Pengaturan.
            'Pengaturan' => ['Pengaturan', ['Pengaturan', 'Users']],
            'Log Aktivitas' => ['Log Aktivitas', ['Log Aktivitas']],
        ];
    }

    /**
     * @param  array<int, string>  $expectedLabels
     */
    #[DataProvider('groupProvider')]
    public function test_group_contains_exactly_the_expected_items(?string $groupLabel, array $expectedLabels): void
    {
        $this->actingAs(User::factory()->supervisor()->create());

        $groups = collect(filament()->getNavigation());

        $group = $groups->first(fn ($g) => $g->getLabel() === $groupLabel);
        $this->assertNotNull($group, "Grup navigasi '{$groupLabel}' tidak ditemukan.");

        $labels = Collection::make($group->getItems())->map(fn ($item) => $item->getLabel())->sort()->values();

        $this->assertSame(collect($expectedLabels)->sort()->values()->all(), $labels->all());
    }

    /**
     * User minta (2026-09-08) urutan grup sidebar dikunci eksplisit --
     * sebelumnya cuma ikut urutan penemuan file discoverPages()/
     * discoverResources() yang implisit (tidak ada `->navigationGroups()`
     * eksplisit di AdminPanelProvider), jadi bisa geser tanpa sengaja
     * kalau ada file baru. Percobaan pertama taruh "Pengaturan" antara
     * Invoicing & Master Data -- dikoreksi user ke urutan final: Inbound,
     * Outbound, Laporan, Invoicing, Master Data, lalu Pengaturan PALING
     * AKHIR. Test ini pastikan urutan RENDER grup, bukan cuma isinya
     * (beda dari test grup di atas yang cuma cek keanggotaan per grup,
     * tidak peduli urutan).
     */
    public function test_navigation_groups_render_in_this_exact_order(): void
    {
        $this->actingAs(User::factory()->supervisor()->create());

        $groups = collect(filament()->getNavigation())->map(fn ($g) => $g->getLabel())->values();

        $this->assertSame(
            [null, 'Inbound', 'Warehouse', 'Outbound', 'Outbound Cepat', 'Laporan', 'Invoicing', 'Master Data', 'Log Aktivitas', 'Pengaturan'],
            $groups->all(),
            'Urutan grup sidebar harus: Home, Inbound, Warehouse, Outbound, Laporan, Invoicing, Master Data, Pengaturan.'
        );
    }

    public function test_collapsed_groups_have_icons_and_accessible_dropdown_names(): void
    {
        $this->actingAs(User::factory()->supervisor()->create());
        $html = $this->get('/cold-storage/admin/home')->assertOk()->getContent();

        foreach (filament()->getNavigation() as $group) {
            if (! $group->getLabel()) {
                continue;
            }

            $this->assertNotNull($group->getIcon());
            $this->assertStringContainsString('aria-label="'.$group->getLabel().'"', $html);
        }

        $this->assertStringContainsString('x-trap.inert.noscroll=', $html);
        $this->assertStringContainsString('x-on:keydown.escape.window=', $html);
    }

    /**
     * "Pick List" & "Cetak Label Cage" fungsinya masih ada (row
     * action/gabungan Daftar Cage), tapi tidak lagi berdiri sendiri di
     * sidebar -- ini beda dari 6 Overview yang benar-benar dihapus
     * filenya, jadi dicek terpisah dari test grup di atas.
     */
    public function test_pick_list_is_not_a_standalone_sidebar_item(): void
    {
        $this->actingAs(User::factory()->supervisor()->create());

        $outboundGroup = collect(filament()->getNavigation())->first(fn ($g) => $g->getLabel() === 'Outbound');
        $labels = Collection::make($outboundGroup->getItems())->map(fn ($item) => $item->getLabel());

        $this->assertFalse($labels->contains('Pick List'));
    }

    /**
     * Route halaman yang disembunyikan dari sidebar TETAP harus jalan
     * (diakses lewat tab bar / row action, bukan 404) -- shouldRegisterNavigation()
     * cuma menyembunyikan dari menu, bukan menghapus route.
     */
    public function test_hidden_pages_are_still_directly_reachable(): void
    {
        $this->actingAs(User::factory()->supervisor()->create());

        $this->get(LaporanAgingStock::getUrl())->assertOk();
        $this->get(LaporanOkupansi::getUrl())->assertOk();
        $this->get(LaporanOutbound::getUrl())->assertOk();
        $this->get(LaporanMovementLog::getUrl())->assertOk();
        $this->get(LaporanInbound::getUrl())->assertOk();
        $this->get(LaporanJatuhTempoPeriode::getUrl())->assertOk();
        $this->get(LaporanPiutang::getUrl())->assertOk();
        $this->get(PickList::getUrl())->assertRedirect(OutboundWork::getUrl());
        $this->get(ListInboundOrders::getUrl())->assertOk();
        $this->get(ScanPutaway::getUrl())->assertOk();
        $this->get(ListCages::getUrl())->assertOk();
    }

    /**
     * Review 3 P5 (2026-09-08): reviewer eksternal cek DOM langsung
     * ("active sidebar items: NONE") saat di tab Piutang/Inbound atau
     * halaman Jatuh Tempo Periode/Pick List -- item sidebar induknya
     * ("Laporan", "Invoice", "Outbound Order") tidak tersorot padahal
     * user masih di dalam menu itu secara konsep. Dites di sini pakai
     * `NavigationItem::isActive()` langsung (bukan scrape HTML/CSS class
     * -- lebih tahan-banting terhadap perubahan styling), dipanggil
     * SETELAH benar-benar mengunjungi tiap URL (supaya request() global
     * mencerminkan route yang sedang aktif, sama seperti kondisi
     * sungguhan) -- lihat LaporanStockByLocation/InvoiceResource/
     * OutboundOrderResource::getNavigationItems() untuk fix-nya.
     */
    #[DataProvider('activeStateProvider')]
    public function test_parent_sidebar_item_stays_active_on_sibling_tab_pages(string $pageClass, string $expectedActiveGroup, string $expectedActiveLabel): void
    {
        $this->actingAs(User::factory()->supervisor()->create());

        $url = $pageClass::getUrl();
        $this->get($url)->assertOk();

        $group = collect(filament()->getNavigation())->first(fn ($g) => $g->getLabel() === $expectedActiveGroup);
        $this->assertNotNull($group, "Grup sidebar '{$expectedActiveGroup}' tidak ditemukan.");

        $item = Collection::make($group->getItems())->first(fn ($item) => $item->getLabel() === $expectedActiveLabel);
        $this->assertNotNull($item, "Item sidebar '{$expectedActiveLabel}' tidak ditemukan di grup '{$expectedActiveGroup}'.");

        $this->assertTrue($item->isActive(), "Item sidebar '{$expectedActiveLabel}' harus tersorot aktif saat di {$url}, tapi tidak.");
    }

    /**
     * Data provider PHPUnit dijalankan SEBELUM app Laravel di-boot untuk
     * test tertentu (facade belum tersedia) -- jadi dikirim NAMA CLASS
     * page-nya saja (string, aman dievaluasi kapan saja), bukan hasil
     * `::getUrl()` (butuh facade `route()`) yang baru dipanggil di dalam
     * body test method di atas, setelah app pasti sudah boot.
     *
     * @return array<string, array{0: class-string, 1: string, 2: string}>
     */
    public static function activeStateProvider(): array
    {
        return [
            'Laporan Inbound' => [LaporanInbound::class, 'Laporan', 'Laporan'],
            'Laporan Outbound' => [LaporanOutbound::class, 'Laporan', 'Laporan'],
            'Laporan Aging Stock' => [LaporanAgingStock::class, 'Laporan', 'Laporan'],
            'Laporan Okupansi' => [LaporanOkupansi::class, 'Laporan', 'Laporan'],
            'Laporan Movement Log' => [LaporanMovementLog::class, 'Laporan', 'Laporan'],
            'Laporan Piutang' => [LaporanPiutang::class, 'Laporan', 'Laporan'],
            'Jatuh Tempo Periode' => [LaporanJatuhTempoPeriode::class, 'Invoicing', 'Invoice'],
            'Outbound Kerja' => [OutboundWork::class, 'Outbound', 'Outbound'],
            'Outbound Cepat' => [OutboundCepat::class, 'Outbound Cepat', 'Outbound Cepat'],
            'Inbound Order & Penimbangan' => [ListInboundOrders::class, 'Inbound', 'Inbound'],
            'Konfirmasi Peletakan' => [ScanPutaway::class, 'Inbound', 'Inbound'],
            'Data Inbound' => [InboundData::class, 'Inbound', 'Inbound'],
            'Data Outbound' => [OutboundData::class, 'Outbound', 'Outbound'],
            'Stok Aktif' => [WarehouseStock::class, 'Warehouse', 'Warehouse'],
            'Detail Cage' => [ListCages::class, 'Warehouse', 'Warehouse'],
            'Peta Kamar' => [RoomMap::class, 'Warehouse', 'Warehouse'],
            'Pindah Lokasi' => [MoveCage::class, 'Warehouse', 'Warehouse'],
        ];
    }
}
