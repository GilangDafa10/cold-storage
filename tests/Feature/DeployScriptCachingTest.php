<?php

namespace Tests\Feature;

use Symfony\Component\Process\Exception\ExceptionInterface;
use Symfony\Component\Process\ExecutableFinder;
use Symfony\Component\Process\Process;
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
        $finder = new ExecutableFinder;
        $bash = $finder->find('bash');
        if (PHP_OS_FAMILY === 'Windows') {
            // Hindari launcher WSL system32 ketika Git Bash tersedia.
            $git = $finder->find('git');
            $candidates = array_merge($git ? [dirname($git).'/../bin/bash.exe', dirname($git).'/bash.exe'] : [], [
                (getenv('ProgramFiles') ?: 'C:/Program Files').'/Git/bin/bash.exe',
            ], array_map(fn ($path) => trim($path, '"').'/bash.exe', explode(PATH_SEPARATOR, getenv('PATH') ?: '')));
            $bash = null;
            foreach (array_unique($candidates) as $candidate) {
                if (! is_file($candidate)) {
                    continue;
                }
                $probe = new Process([$candidate, '--version']);
                try {
                    $probe->setTimeout(10)->run();
                } catch (ExceptionInterface) {
                    continue;
                }
                if ($probe->isSuccessful()) {
                    $bash = $candidate;
                    break;
                }
            }
            if ($bash === null) {
                $this->markTestSkipped('Bash tidak dapat digunakan di Windows; syntax check wajib tetap dijalankan pada CI Linux.');
            }
        }

        $this->assertNotNull($bash, 'Bash harus tersedia pada runner CI untuk memeriksa deploy.sh.');
        $process = new Process([$bash, '-n', base_path('deploy/scripts/deploy.sh')]);
        $process->setTimeout(15)->run();

        $this->assertTrue($process->isSuccessful(), "deploy.sh punya syntax error bash:\n".$process->getOutput().$process->getErrorOutput());
    }

    public function test_deploy_script_rebuilds_config_route_view_cache_after_clearing_them(): void
    {
        $script = file_get_contents(base_path('deploy/scripts/deploy.sh'));

        // Sejak fix rollback trap (lihat test rollback_clears_cache_left_by_a_failed_attempt
        // di bawah), 'php artisan optimize:clear' muncul DUA KALI di file ini
        // -- sekali di dalam rollback() (jaga-jaga kalau deploy gagal
        // separuh jalan), sekali lagi di alur normal sebelum rebuild cache.
        // Cari dari marker log yang cuma ada di alur normal supaya
        // $clearPos tetap nunjuk ke yang benar, bukan ketiban match
        // pertama di dalam rollback().
        $normalFlowMarker = strpos($script, 'log "Clearing cached config/routes/views"');
        $this->assertNotFalse($normalFlowMarker, 'deploy.sh harus punya langkah clear cache di alur normal (bukan cuma di rollback trap).');

        $clearPos = strpos($script, 'php artisan optimize:clear', $normalFlowMarker);
        $this->assertNotFalse($clearPos, 'deploy.sh harus tetap clear cache lama sebelum deploy baru jalan.');

        foreach (['php artisan config:cache', 'php artisan route:cache', 'php artisan view:cache'] as $cacheCommand) {
            $pos = strpos($script, $cacheCommand);
            $this->assertNotFalse($pos, "deploy.sh harus menjalankan \"{$cacheCommand}\" -- tanpa ini production jalan tanpa cache sama sekali.");
            $this->assertGreaterThan($clearPos, $pos, "\"{$cacheCommand}\" harus dijalankan SETELAH optimize:clear, bukan sebelum (kalau sebelum, langsung dibersihkan lagi).");
        }
    }

    /**
     * Insiden production 2026-09-07 09:42 WIB (deploy PR #68): `config:cache`
     * sukses, lalu `route:cache` gagal (route.upload-file dobel nama --
     * lihat AppServiceProviderUrlSubpathTest) -- rollback trap balikin
     * KODE ke commit lama (`git checkout --detach`), tapi bootstrap/cache/
     * masih berisi config cache yang dibangun dari kode BARU. `git
     * checkout` tidak pernah menyentuh bootstrap/cache/ (gitignored),
     * jadi tanpa langkah eksplisit ini, "rollback" cuma setengah jalan:
     * kode lama + cache basi dari kode baru, bukan benar-benar balik ke
     * state yang terakhir kali sungguhan jalan normal.
     */
    public function test_rollback_trap_clears_cache_left_by_a_failed_deploy_attempt(): void
    {
        $script = file_get_contents(base_path('deploy/scripts/deploy.sh'));

        $rollbackFnPos = strpos($script, 'rollback() {');
        $this->assertNotFalse($rollbackFnPos, 'deploy.sh harus punya fungsi rollback().');

        $trapPos = strpos($script, 'trap rollback EXIT');
        $this->assertNotFalse($trapPos, 'deploy.sh harus tetap pasang trap rollback di EXIT.');
        $this->assertGreaterThan($rollbackFnPos, $trapPos, 'trap harus dipasang SETELAH fungsi rollback() didefinisikan.');

        $rollbackBody = substr($script, $rollbackFnPos, $trapPos - $rollbackFnPos);

        $this->assertStringContainsString('git checkout --detach', $rollbackBody, 'rollback() harus tetap mengembalikan kode ke commit sebelumnya.');
        $this->assertStringContainsString('php artisan optimize:clear', $rollbackBody, 'rollback() harus membersihkan cache config/route/view supaya tidak meninggalkan kode lama + cache basi dari deploy yang gagal.');

        $checkoutPos = strpos($rollbackBody, 'git checkout --detach');
        $rollbackClearPos = strpos($rollbackBody, 'php artisan optimize:clear');
        $this->assertGreaterThan($checkoutPos, $rollbackClearPos, 'clear cache di rollback() harus SETELAH checkout kode lama, bukan sebelum.');
    }
}
