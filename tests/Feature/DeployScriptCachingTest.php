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

    public function test_activation_checks_schema_before_pausing_or_switching_code(): void
    {
        $script = file_get_contents(base_path('deploy/scripts/deploy.sh'));
        $this->assertStringContainsString('DEPLOY_SHA:?', $script);
        $check = strpos($script, 'php artisan migrate:status --pending=1');
        $activate = strpos($script, 'git checkout --detach "$target"');
        $this->assertNotFalse($check);
        $this->assertNotFalse($activate);
        $this->assertLessThan($activate, $check);
        $this->assertStringNotContainsString('php artisan migrate --force', $script);
    }

    public function test_rollback_restores_old_artifacts_then_rebuilds_runtime_before_resuming(): void
    {
        $script = file_get_contents(base_path('deploy/scripts/deploy.sh'));
        $rollback = substr($script, strpos($script, 'rollback()'), strpos($script, 'trap rollback EXIT') - strpos($script, 'rollback()'));
        $previous = 0;
        foreach (['git checkout --detach "$previous"', 'mv "$stage/old/$path" "$path"', 'refresh_runtime', 'pm2 restart "$worker"', 'php artisan up'] as $step) {
            $position = strpos($rollback, $step);
            $this->assertNotFalse($position);
            $this->assertGreaterThan($previous, $position);
            $previous = $position;
        }
    }
}
