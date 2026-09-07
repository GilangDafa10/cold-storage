<?php

namespace Tests\Feature;

use Tests\TestCase;

/**
 * Review 2 O2 (2026-09-07): deploy/scripts/deploy.sh dulu men-clear
 * cache config/routes/views SETIAP deploy (`php artisan optimize:clear`)
 * tapi TIDAK PERNAH membangunnya ulang -- production jalan tanpa cache
 * sama sekali di request manapun, kandidat kuat penyebab "semua dropdown
 * pencarian butuh 8-15 detik" (database cuma belasan baris, query manual
 * cuma ~47ms -- overhead-nya di bootstrap per-request, bukan query).
 *
 * Ini bukan test PHP biasa (deploy.sh murni bash, tidak ada yang
 * mengeksekusi script produksi ini dari test suite) -- cuma memastikan
 * urutan perintah yang benar tetap ada di file-nya, supaya kalau nanti
 * ada yang "membersihkan"/menyederhanakan deploy.sh dan tanpa sadar
 * menghapus baris cache-rebuild ini, test ini yang gagal duluan.
 */
class DeployScriptCachingTest extends TestCase
{
    public function test_deploy_script_is_valid_bash_syntax(): void
    {
        exec('bash -n '.escapeshellarg(base_path('deploy/scripts/deploy.sh')).' 2>&1', $output, $exitCode);

        $this->assertSame(0, $exitCode, "deploy.sh punya syntax error bash:\n".implode("\n", $output));
    }

    public function test_deploy_script_rebuilds_config_route_view_cache_after_clearing_them(): void
    {
        $script = file_get_contents(base_path('deploy/scripts/deploy.sh'));

        $clearPos = strpos($script, 'php artisan optimize:clear');
        $this->assertNotFalse($clearPos, 'deploy.sh harus tetap clear cache lama sebelum deploy baru jalan.');

        foreach (['php artisan config:cache', 'php artisan route:cache', 'php artisan view:cache'] as $cacheCommand) {
            $pos = strpos($script, $cacheCommand);
            $this->assertNotFalse($pos, "deploy.sh harus menjalankan \"{$cacheCommand}\" -- tanpa ini production jalan tanpa cache sama sekali.");
            $this->assertGreaterThan($clearPos, $pos, "\"{$cacheCommand}\" harus dijalankan SETELAH optimize:clear, bukan sebelum (kalau sebelum, langsung dibersihkan lagi).");
        }
    }
}
