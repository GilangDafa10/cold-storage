<?php

namespace Tests\Feature;

use App\Providers\AppServiceProvider;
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
}
