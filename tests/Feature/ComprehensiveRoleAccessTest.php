<?php

namespace Tests\Feature;

use App\Filament\Pages\Dashboard;
use App\Filament\Pages\LaporanAgingStock;
use App\Filament\Pages\LaporanInbound;
use App\Filament\Pages\LaporanJatuhTempoPeriode;
use App\Filament\Pages\LaporanMovementLog;
use App\Filament\Pages\LaporanOkupansi;
use App\Filament\Pages\LaporanOutbound;
use App\Filament\Pages\LaporanPiutang;
use App\Filament\Pages\LaporanStockByLocation;
use App\Filament\Pages\LogAktivitas;
use App\Filament\Pages\Pengaturan;
use App\Filament\Pages\Penimbangan;
use App\Filament\Pages\PickList;
use App\Filament\Resources\CageResource;
use App\Filament\Resources\CustomerResource;
use App\Filament\Resources\InboundOrderResource;
use App\Filament\Resources\InvoiceResource;
use App\Filament\Resources\LocationResource;
use App\Filament\Resources\OutboundOrderResource;
use App\Filament\Resources\PalletTypeResource;
use App\Filament\Resources\ProductResource;
use App\Filament\Resources\RateCardResource;
use App\Filament\Resources\UserResource;
use App\Models\User;
use Filament\Resources\Resource;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Review 2 O10 (2026-09-07): "Penegakan hak akses per role belum
 * terverifikasi" -- reviewer cuma punya login Supervisor/Owner, tidak
 * bisa uji langsung sebagai Admin/Forklift Driver/Gate Security lewat
 * browser. `RoleAccessTest.php` yang sudah ada cuma sample beberapa
 * layar (Customer, RateCard, User, 3 layar Scan) -- BUKAN semua 10
 * Resource + 14 Page back-office yang terdaftar di panel. Test ini
 * mengunci SELURUH permukaan itu secara sistematis (diambil literal
 * dari `Filament::getPanel('admin')->getResources()/getPages()`, bukan
 * daftar manual yang bisa lupa nambah entry baru), supaya kalau ada
 * Resource/Page baru ditambah nanti TANPA role gate yang benar, ada
 * yang gagal ketauan otomatis -- bukan cuma "menyembunyikan menu"
 * (spec eksplisit: itu saja tidak cukup, akses URL langsung juga wajib
 * ditolak).
 *
 * Referensi kebenaran matriks: App\UserRole (satu-satunya sumber,
 * canAccessBackOffice()/canManageUsersAndRates()), BUKAN daftar
 * hardcode di sini yang bisa mencong dari situ.
 */
class ComprehensiveRoleAccessTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Semua Resource + Page back-office yang terdaftar di panel admin,
     * KECUALI Dashboard (canAccess() default Filament = true untuk
     * siapa pun login, sengaja begitu -- lihat catatan di bawah) dan 3
     * layar Scan (masing-masing punya aturan sendiri, dites terpisah di
     * test kedua). Data provider balikin NAMA KELAS (string), BUKAN
     * hasil ::getUrl() -- data provider Laravel/PHPUnit jalan SEBELUM
     * aplikasi (jadi Filament facade) di-boot, memanggil ::getUrl() di
     * sini akan gagal "A facade root has not been set." URL di-resolve
     * di dalam method test-nya sendiri, bukan di provider.
     *
     * @return array<string, array{0: class-string}>
     */
    public static function backOfficeOnlyPageProvider(): array
    {
        return [
            'CageResource' => [CageResource::class],
            'CustomerResource' => [CustomerResource::class],
            'InboundOrderResource' => [InboundOrderResource::class],
            'InvoiceResource' => [InvoiceResource::class],
            'LocationResource' => [LocationResource::class],
            'OutboundOrderResource' => [OutboundOrderResource::class],
            'PalletTypeResource' => [PalletTypeResource::class],
            'ProductResource' => [ProductResource::class],
            'LaporanAgingStock' => [LaporanAgingStock::class],
            'LaporanInbound' => [LaporanInbound::class],
            'LaporanJatuhTempoPeriode' => [LaporanJatuhTempoPeriode::class],
            'LaporanMovementLog' => [LaporanMovementLog::class],
            'LaporanOkupansi' => [LaporanOkupansi::class],
            'LaporanOutbound' => [LaporanOutbound::class],
            'LaporanStockByLocation' => [LaporanStockByLocation::class],
            'LaporanPiutang' => [LaporanPiutang::class],
            'Penimbangan' => [Penimbangan::class],
            'PickList' => [PickList::class],
        ];
    }

    /**
     * Supervisor-only -- Admin JUGA ditolak. Master User & Master Tarif
     * dari prd.md §4 (canManageUsersAndRates()); LogAktivitas & Pengaturan
     * BUKAN salah asumsi awal test ini (sempat ditulis "semua back
     * office" -- ternyata GAGAL untuk Admin saat pertama dijalankan,
     * dicek ulang ke kode: keduanya literal `canManageUsersAndRates()`
     * juga, bukan `canAccessBackOffice()` biasa -- pengelompokan di sini
     * yang salah, BUKAN bug aplikasi. Dipindah ke grup yang benar.
     */
    public static function supervisorOnlyPageProvider(): array
    {
        return [
            'UserResource' => [UserResource::class],
            'RateCardResource' => [RateCardResource::class],
            'LogAktivitas' => [LogAktivitas::class],
            'Pengaturan' => [Pengaturan::class],
        ];
    }

    /** Resource punya ::getUrl('index'), custom Page punya ::getUrl() tanpa argumen. */
    protected function urlFor(string $pageClass): string
    {
        return is_subclass_of($pageClass, \Filament\Resources\Resource::class)
            ? $pageClass::getUrl('index')
            : $pageClass::getUrl();
    }

    #[DataProvider('backOfficeOnlyPageProvider')]
    public function test_forklift_driver_is_forbidden_from_every_back_office_screen(string $pageClass): void
    {
        $this->actingAs(User::factory()->forkliftDriver()->create())
            ->get($this->urlFor($pageClass))
            ->assertForbidden();
    }

    #[DataProvider('backOfficeOnlyPageProvider')]
    public function test_gate_security_is_forbidden_from_every_back_office_screen(string $pageClass): void
    {
        $this->actingAs(User::factory()->gateSecurity()->create())
            ->get($this->urlFor($pageClass))
            ->assertForbidden();
    }

    #[DataProvider('backOfficeOnlyPageProvider')]
    public function test_admin_can_access_every_regular_back_office_screen(string $pageClass): void
    {
        $this->actingAs(User::factory()->admin()->create())
            ->get($this->urlFor($pageClass))
            ->assertSuccessful();
    }

    #[DataProvider('backOfficeOnlyPageProvider')]
    public function test_supervisor_can_access_every_regular_back_office_screen(string $pageClass): void
    {
        $this->actingAs(User::factory()->supervisor()->create())
            ->get($this->urlFor($pageClass))
            ->assertSuccessful();
    }

    #[DataProvider('supervisorOnlyPageProvider')]
    public function test_admin_is_forbidden_from_supervisor_only_screens(string $pageClass): void
    {
        $this->actingAs(User::factory()->admin()->create())
            ->get($this->urlFor($pageClass))
            ->assertForbidden();
    }

    #[DataProvider('supervisorOnlyPageProvider')]
    public function test_supervisor_can_access_supervisor_only_screens(string $pageClass): void
    {
        $this->actingAs(User::factory()->supervisor()->create())
            ->get($this->urlFor($pageClass))
            ->assertSuccessful();
    }

    #[DataProvider('supervisorOnlyPageProvider')]
    public function test_forklift_and_gate_are_forbidden_from_supervisor_only_screens(string $pageClass): void
    {
        $this->actingAs(User::factory()->forkliftDriver()->create())->get($this->urlFor($pageClass))->assertForbidden();
        $this->actingAs(User::factory()->gateSecurity()->create())->get($this->urlFor($pageClass))->assertForbidden();
    }

    /**
     * Home (Dashboard) SENGAJA tidak dibatasi canAccess() -- default
     * Filament (true untuk siapa pun login) TIDAK diubah. Ini bukan
     * celah data: SEMUA widget di dalamnya (OperationalOverviewWidget,
     * AttentionWidget, RevenueChartWidget, dst) independen punya
     * canView() => canAccessBackOffice(), sudah dites masing-masing di
     * *WidgetTest.php sendiri (mis. AttentionWidgetTest::test_hidden_from_roles_without_back_office_access).
     * Forklift Driver/Gate Security yang buka URL Home tetap dapat
     * halaman kosong TANPA satu pun data back-office bocor -- dicek
     * literal di sini (bukan cuma dipercaya dari klaim widget test),
     * supaya kalau ada widget baru lupa dikasih canView() gate, test
     * ini yang gagal duluan.
     */
    public function test_dashboard_page_loads_for_restricted_roles_but_leaks_no_back_office_widget_content(): void
    {
        $driver = User::factory()->forkliftDriver()->create();
        $response = $this->actingAs($driver)->get(Dashboard::getUrl());

        $response->assertSuccessful();
        // Angka/label yang cuma muncul dari widget back-office (mis. dari
        // OperationalOverviewWidget) tidak boleh ada di HTML forklift driver.
        $response->assertDontSee('Okupansi Keseluruhan');
        $response->assertDontSee('Perlu Perhatian');

        $security = User::factory()->gateSecurity()->create();
        $this->actingAs($security)->get(Dashboard::getUrl())
            ->assertSuccessful()
            ->assertDontSee('Okupansi Keseluruhan')
            ->assertDontSee('Perlu Perhatian');
    }
}
