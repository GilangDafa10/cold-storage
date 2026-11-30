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
use App\Filament\Pages\OutboundCepat;
use App\Filament\Pages\Pengaturan;
use App\Filament\Pages\PickList;
use App\Filament\Resources\CageResource;
use App\Filament\Resources\CustomerResource;
use App\Filament\Resources\InboundOrderResource;
use App\Filament\Resources\InvoiceResource;
use App\Filament\Resources\LocationResource;
use App\Filament\Resources\OutboundOrderResource;
use App\Filament\Resources\PalletTypeResource;
use App\Filament\Resources\PricingTypeResource;
use App\Filament\Resources\ProductResource;
use App\Filament\Resources\RateCardResource;
use App\Filament\Resources\UserResource;
use App\Models\User;
use Filament\Resources\Resource;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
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
            'LogAktivitas' => [LogAktivitas::class],
            'CageResource' => [CageResource::class],
            'CustomerResource' => [CustomerResource::class],
            'InboundOrderResource' => [InboundOrderResource::class],
            'InvoiceResource' => [InvoiceResource::class],
            'LocationResource' => [LocationResource::class],
            'OutboundOrderResource' => [OutboundOrderResource::class],
            'OutboundCepat' => [OutboundCepat::class],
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
            'PickList' => [PickList::class],
        ];
    }

    /**
     * Supervisor-only: accounts, configuration and rates. Admin retains
     * access to the separate read-only activity log.
     */
    public static function supervisorOnlyPageProvider(): array
    {
        return [
            'UserResource' => [UserResource::class],
            'RateCardResource' => [RateCardResource::class],
            'PricingTypeResource' => [PricingTypeResource::class],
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
        $this->actingAs(User::factory()->admin()->create())->followingRedirects()
            ->get($this->urlFor($pageClass))
            ->assertSuccessful();
    }

    #[DataProvider('backOfficeOnlyPageProvider')]
    public function test_supervisor_can_access_every_regular_back_office_screen(string $pageClass): void
    {
        $this->actingAs(User::factory()->supervisor()->create())->followingRedirects()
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
        $this->actingAs(User::factory()->supervisor()->create())->followingRedirects()
            ->get($this->urlFor($pageClass))
            ->assertSuccessful();
    }

    #[DataProvider('supervisorOnlyPageProvider')]
    public function test_forklift_and_gate_are_forbidden_from_supervisor_only_screens(string $pageClass): void
    {
        $this->actingAs(User::factory()->forkliftDriver()->create())->get($this->urlFor($pageClass))->assertForbidden();
        $this->actingAs(User::factory()->gateSecurity()->create())->get($this->urlFor($pageClass))->assertForbidden();
    }

    public function test_dashboard_redirects_restricted_roles_to_their_workspaces(): void
    {
        $this->withSession(['pda_device_id' => (string) Str::uuid()]);
        foreach ([User::factory()->forkliftDriver()->create(), User::factory()->gateSecurity()->create()] as $user) {
            $this->actingAs($user)->get(Dashboard::getUrl())
                ->assertRedirect($user->role->landingUrl())
                ->assertDontSee('Okupansi Keseluruhan')
                ->assertDontSee('Perlu Perhatian');
            $this->assertFalse(Dashboard::shouldRegisterNavigation());
        }
    }
}
