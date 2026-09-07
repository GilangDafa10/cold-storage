<?php

namespace Tests\Feature;

use App\Providers\AppServiceProvider;
use Illuminate\Container\Container;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\Facade;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/**
 * Regresi test-dev-a.md #12, lapis 4: link "Download .xlsx" di notifikasi
 * Export Excel 404 di production -- `route('filament.exports.download', ...)`
 * (dipanggil dari vendor, Filament\Actions\Exports\Enums\ExportFormat)
 * menghasilkan path tanpa subpath /cold-storage, padahal nginx cuma
 * meneruskan /cold-storage/* ke app ini. Root cause: rute itu didaftarkan
 * package terpisah (Filament\Actions\ActionsServiceProvider, prefix polos
 * "filament") di luar path("cold-storage/admin") milik Panel, dan config
 * `filament.system_route_prefix` yang jadi prefix itu dibaca APA ADANYA
 * (bukan lazy) saat rute itu didaftarkan.
 *
 * `phpunit.xml` sengaja override APP_URL ke http://localhost (tanpa subpath)
 * supaya helper testing macam $this->get('/') tidak ikut ke-prefix -- artinya
 * skenario subpath ini TIDAK PERNAH tersentuh test biasa. Makanya di sini
 * dites langsung terhadap method provider-nya, bukan lewat request HTTP
 * penuh (routing subpath sudah dibuktikan manual: `APP_URL=.../cold-storage
 * php artisan route:list` menunjukkan rute yang benar setelah fix ini).
 */
class AppServiceProviderUrlSubpathTest extends TestCase
{
    public function test_register_prefixes_filament_system_route_prefix_when_app_url_has_a_subpath(): void
    {
        config(['app.url' => 'https://intern.getcore.id/cold-storage']);
        config(['filament.system_route_prefix' => 'filament']);

        (new AppServiceProvider($this->app))->register();

        $this->assertSame('/cold-storage/filament', config('filament.system_route_prefix'));
    }

    public function test_register_leaves_filament_system_route_prefix_untouched_without_a_subpath(): void
    {
        config(['app.url' => 'http://localhost']);
        config(['filament.system_route_prefix' => 'filament']);

        (new AppServiceProvider($this->app))->register();

        $this->assertSame('filament', config('filament.system_route_prefix'));
    }

    /**
     * Regresi deploy production 2026-09-07 09:42 WIB (PR #68): boot()
     * sebelumnya mendaftarkan route BARU `Route::post(...)->name(
     * 'livewire.upload-file')` di atas route yang SUDAH didaftarkan
     * Livewire sendiri (SupportFileUploads::provide(), root-relative,
     * nama sama persis) -- jalan normal tanpa cache (Laravel toleran ke
     * nama dobel saat runtime, matching URI beda tetap jalan), tapi
     * `php artisan route:cache` menolak dua objek Route bernama sama saat
     * serialize (LogicException di AbstractRouteCollection::compile()),
     * gagalkan deploy dan meninggalkan production dengan config cache
     * basi (lihat PROGRESS.md).
     *
     * Percobaan kedua (PR #69) ganti ke Route::setUri() di tempat (bukan
     * daftar baru) + Route::getByName() untuk cari route Livewire yang
     * sudah ada, dibungkus $this->app->booted() supaya order-independent
     * -- deploy BERIKUTNYA (2026-09-07 10:11 WIB, run 34110169689) GAGAL
     * LAGI, error identik. Root cause SESUNGGUHNYA baru ketemu lewat
     * boot aplikasi asli dari nol (bukan simulasi test di bawah, yang
     * gagal juga menjaring ini -- lihat test kedua di bawah): getByName()
     * baca dari `nameList`, index TERPISAH yang cuma keisi ulang lewat
     * refreshNameLookups() -- Laravel sendiri baru manggil itu lewat
     * booted() callback DI Illuminate\Foundation\Support\Providers\
     * RouteServiceProvider, dan urutan callback KITA vs PUNYA LARAVEL di
     * `bootedCallbacks` (FIFO berdasar urutan register, BUKAN dijamin
     * belakangan) ternyata KITA duluan -- getByName() SELALU null di
     * momen itu, walau route Livewire sudah fisik terdaftar. Fix final:
     * cari route dengan iterasi + baca $route->getName() langsung dari
     * objeknya (retargetLivewireFileRoute()), bukan lewat index yang bisa
     * basi. Dibuktikan manual: `APP_URL=.../cold-storage php artisan
     * route:cache` sungguhan sukses setelah fix ini (sebelumnya gagal
     * identik dengan pesan error production).
     *
     * `phpunit.xml` override APP_URL tanpa subpath supaya helper testing
     * ($this->get('/') dkk) tidak ikut ke-prefix -- jadi skenario subpath
     * TIDAK PERNAH tersentuh test HTTP biasa, dan boot() cuma jalan SEKALI
     * secara alami tanpa blok subpath ini aktif sama sekali. Test manapun
     * yang cuma manggil `(new AppServiceProvider($this->app))->boot()`
     * MANUAL setelah app sudah selesai boot (seperti percobaan test
     * pertama yang dihapus di sini) TIDAK bisa menjaring bug FIFO
     * booted()-callback ini -- app yang "sudah selesai boot" selalu
     * punya nameList yang sudah lebih dulu di-refresh oleh
     * RouteServiceProvider dari siklus boot ASLI (subpath belum aktif
     * saat itu), jadi getByName() versi lama tetap "kelihatan" jalan di
     * situ walau SALAH di production. Satu-satunya cara jujur menguji
     * ini: boot APLIKASI BARU DARI NOL dengan APP_URL subpath aktif SEJAK
     * AWAL (persis RouteCacheCommand::getFreshApplication(), yang dipakai
     * `route:cache` sungguhan) -- itu yang dilakukan test di bawah.
     */
    public function test_a_completely_fresh_application_boot_registers_livewire_file_routes_without_duplicate_names(): void
    {
        $originalContainer = Container::getInstance();
        $originalUrlEnv = $_ENV['APP_URL'] ?? null;
        $originalUrlServer = $_SERVER['APP_URL'] ?? null;

        $subpathUrl = 'https://intern.getcore.id/cold-storage';
        putenv("APP_URL={$subpathUrl}");
        $_ENV['APP_URL'] = $subpathUrl;
        $_SERVER['APP_URL'] = $subpathUrl;

        try {
            // Sama persis dengan RouteCacheCommand::getFreshApplication():
            // require bootstrap/app.php dari nol (provider register+boot
            // sungguhan, urutan asli, TIDAK disimulasikan) lalu bootstrap
            // lewat console kernel -- inilah yang benar-benar dijalankan
            // `php artisan route:cache` di production.
            $freshApp = require base_path('bootstrap/app.php');
            $freshApp->make(Kernel::class)->bootstrap();

            $routes = $freshApp->make('router')->getRoutes();

            $uploadRoutes = collect($routes)->filter(fn ($r) => $r->getName() === 'livewire.upload-file');
            $previewRoutes = collect($routes)->filter(fn ($r) => $r->getName() === 'livewire.preview-file');

            $this->assertCount(1, $uploadRoutes, 'boot aplikasi dari nol harus cuma hasilkan SATU route livewire.upload-file -- dua objek nama sama gagal di-cache.');
            $this->assertCount(1, $previewRoutes, 'boot aplikasi dari nol harus cuma hasilkan SATU route livewire.preview-file -- dua objek nama sama gagal di-cache.');

            $this->assertSame('cold-storage/livewire/upload-file', $uploadRoutes->first()->uri());
            $this->assertSame('cold-storage/livewire/preview-file/{filename}', $previewRoutes->first()->uri());

            // Ini persis yang dipakai RouteCacheCommand::getFreshApplication()
            // + buildRouteCacheFile() -- kalau ada nama route dobel, ini
            // yang melempar LogicException (persis error production).
            $routes->refreshNameLookups();
            $routes->compile();
            $this->addToAssertionCount(1); // sampai baris ini tanpa exception = lolos
        } finally {
            // WAJIB: require bootstrap/app.php di atas membuat Application
            // BARU, dan constructor-nya sendiri manggil
            // Container::setInstance($this) -- container global (dipakai
            // app()/Facade di SELURUH test lain dalam proses PHPUnit yang
            // sama) harus dikembalikan, atau test-test SETELAH ini bisa
            // resolve ke aplikasi yang salah/sudah "mati".
            Container::setInstance($originalContainer);
            Facade::setFacadeApplication($originalContainer);

            if ($originalUrlEnv === null) {
                putenv('APP_URL');
                unset($_ENV['APP_URL']);
            } else {
                putenv("APP_URL={$originalUrlEnv}");
                $_ENV['APP_URL'] = $originalUrlEnv;
            }

            if ($originalUrlServer === null) {
                unset($_SERVER['APP_URL']);
            } else {
                $_SERVER['APP_URL'] = $originalUrlServer;
            }
        }
    }

    /**
     * Pelengkap test di atas (bukan pengganti): membuktikan
     * retargetLivewireFileRoute() sendiri (dipanggil langsung, tanpa boot
     * aplikasi penuh) benar-benar menimpa URI route yang sudah ada di
     * tempat -- lebih cepat & lebih presisi untuk menguji logic method-nya
     * sendiri, terpisah dari soal timing boot yang sudah dibuktikan di
     * atas.
     */
    public function test_boot_retargets_livewire_file_upload_routes_without_duplicating_the_route_name(): void
    {
        $this->assertNotNull(
            collect(Route::getRoutes())->first(fn ($r) => $r->getName() === 'livewire.upload-file'),
            'prasyarat: Livewire harus sudah daftar route ini duluan'
        );

        config(['app.url' => 'https://intern.getcore.id/cold-storage']);

        (new AppServiceProvider($this->app))->boot();

        $uploadRoutes = collect(Route::getRoutes())->filter(fn ($r) => $r->getName() === 'livewire.upload-file');
        $previewRoutes = collect(Route::getRoutes())->filter(fn ($r) => $r->getName() === 'livewire.preview-file');

        $this->assertCount(1, $uploadRoutes, 'harus cuma SATU route bernama livewire.upload-file -- dua objek route nama sama gagal di-cache');
        $this->assertCount(1, $previewRoutes, 'harus cuma SATU route bernama livewire.preview-file -- dua objek route nama sama gagal di-cache');

        $this->assertSame('cold-storage/livewire/upload-file', $uploadRoutes->first()->uri());
        $this->assertSame('cold-storage/livewire/preview-file/{filename}', $previewRoutes->first()->uri());
    }
}
