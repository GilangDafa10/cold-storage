<?php

use App\Support\LocalDevelopmentServer;
use Symfony\Component\Process\Process;

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit(1);
}

$projectPath = dirname(__DIR__);
if (! is_file($projectPath.'/vendor/autoload.php')) {
    fwrite(STDERR, "Dependency belum tersedia. Jalankan composer install terlebih dahulu.\n");
    exit(1);
}
require $projectPath.'/vendor/autoload.php';

try {
    $options = LocalDevelopmentServer::parseOptions(array_slice($argv, 1));
    if ($options['help']) {
        fwrite(STDOUT, "Server development lokal dengan OPcache (bukan server production).\n\ncomposer serve:fast -- [--port=8000] [--check] [--help]\n\nHanya 127.0.0.1; Ctrl+C untuk berhenti. --check memeriksa kesiapan tanpa memulai server.\nphp artisan serve tetap tersedia sebagai alternatif biasa.\n");
        exit(0);
    }

    $plan = (new LocalDevelopmentServer($projectPath))->prepare($options['port']);
    fwrite(STDOUT, "OPcache aktif; perubahan file diperiksa setiap request.\n");
    if ($options['check']) {
        fwrite(STDOUT, 'PHP: '.PHP_BINARY."\nPort: {$plan['port']} tersedia. Pemeriksaan selesai; server belum dimulai.\n");
        exit(0);
    }

    fwrite(STDOUT, "Server lokal: http://localhost:{$plan['port']}/cold-storage/admin\nHanya loopback 127.0.0.1. Ctrl+C untuk berhenti.\n");
    $server = new Process($plan['command'], $plan['cwd'], ['PHP_CLI_SERVER_WORKERS' => false]);
    $server->setTimeout(null);
    // Ensure the owned child is stopped when the launcher exits.
    register_shutdown_function(static function () use ($server): void {
        if ($server->isRunning()) {
            $server->stop(1);
        }
    });
    exit($server->run(static function (string $type, string $output): void {
        fwrite($type === Process::ERR ? STDERR : STDOUT, $output);
    }));
} catch (Throwable $error) {
    fwrite(STDERR, $error->getMessage()."\n");
    exit(1);
}
