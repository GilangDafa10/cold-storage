<?php

namespace Tests\Feature;

use App\Providers\AppServiceProvider;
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
     * nama sama persis) -- jalan normal tanpa cache (last-registered
     * menang di nameList), tapi `php artisan route:cache` menolak dua
     * objek Route bernama sama saat serialize (LogicException di
     * AbstractRouteCollection::compile()), gagalkan deploy dan
     * meninggalkan production dengan config cache basi (lihat PROGRESS.md).
     * phpunit.xml override APP_URL tanpa subpath supaya helper testing
     * ($this->get('/') dkk) tidak ikut ke-prefix -- jadi skenario subpath
     * ini TIDAK PERNAH tersentuh test HTTP biasa (sama seperti alasan test
     * di atas manggil provider langsung), dan lubang ini yang bikin bug
     * routenya lolos sampai ke production. Test ini menutup lubang itu:
     * pastikan HANYA SATU objek Route per nama, dan compile() -- persis
     * yang dipanggil route:cache -- tidak meledak.
     */
    public function test_boot_retargets_livewire_file_upload_routes_without_duplicating_the_route_name(): void
    {
        // Livewire sendiri (LivewireServiceProvider::boot(), lewat
        // SupportFileUploads::provide()) sudah mendaftarkan
        // 'livewire.upload-file'/'livewire.preview-file' root-relative
        // duluan sebagai bagian dari boot aplikasi normal test ini --
        // persis kondisi di production sebelum provider kita jalan.
        $this->assertNotNull(Route::getRoutes()->getByName('livewire.upload-file'), 'prasyarat: Livewire harus sudah daftar route ini duluan');

        config(['app.url' => 'https://intern.getcore.id/cold-storage']);

        (new AppServiceProvider($this->app))->boot();

        $uploadRoutes = collect(Route::getRoutes())->filter(fn ($r) => $r->getName() === 'livewire.upload-file');
        $previewRoutes = collect(Route::getRoutes())->filter(fn ($r) => $r->getName() === 'livewire.preview-file');

        $this->assertCount(1, $uploadRoutes, 'harus cuma SATU route bernama livewire.upload-file -- dua objek route nama sama gagal di-cache');
        $this->assertCount(1, $previewRoutes, 'harus cuma SATU route bernama livewire.preview-file -- dua objek route nama sama gagal di-cache');

        $this->assertSame('cold-storage/livewire/upload-file', $uploadRoutes->first()->uri());
        $this->assertSame('cold-storage/livewire/preview-file/{filename}', $previewRoutes->first()->uri());

        // Ini persis panggilan yang dipakai `php artisan route:cache`
        // (RouteCacheCommand::buildRouteCacheFile()) -- kalau ada nama
        // route dobel, ini yang melempar LogicException.
        Route::getRoutes()->refreshNameLookups();
        Route::getRoutes()->compile();
        $this->addToAssertionCount(1); // sampai baris ini tanpa exception = lolos
    }
}
