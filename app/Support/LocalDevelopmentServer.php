<?php

namespace App\Support;

use InvalidArgumentException;
use RuntimeException;
use Symfony\Component\Process\Process;

class LocalDevelopmentServer
{
    public function __construct(
        private readonly string $projectPath,
        private readonly string $phpBinary = PHP_BINARY,
        private readonly array $phpArguments = [],
    ) {}

    /** @return array{port: int, check: bool, help: bool} */
    public static function parseOptions(array $arguments): array
    {
        $options = ['port' => 8000, 'check' => false, 'help' => false];
        $portWasSet = false;

        for ($index = 0; $index < count($arguments); $index++) {
            $argument = $arguments[$index];
            if (in_array($argument, ['--check', '--help'], true)) {
                $options[substr($argument, 2)] = true;

                continue;
            }

            if ($argument === '--port') {
                $value = $arguments[++$index] ?? '';
            } elseif (str_starts_with($argument, '--port=')) {
                $value = substr($argument, 7);
            } else {
                throw new InvalidArgumentException('Opsi tidak dikenal. Gunakan --help. Server hanya tersedia di loopback lokal.');
            }

            if ($portWasSet || ! ctype_digit($value) || (int) $value < 1024 || (int) $value > 65535) {
                throw new InvalidArgumentException('Port harus satu bilangan antara 1024 dan 65535.');
            }

            $options['port'] = (int) $value;
            $portWasSet = true;
        }

        return $options;
    }

    /**
     * Probe a fresh PHP process: parent CLI flags are not inherited by children.
     * No Laravel boot, database changes, or global PHP configuration writes.
     */
    public function prepare(int $port): array
    {
        if ($port < 1024 || $port > 65535) {
            throw new InvalidArgumentException('Port harus antara 1024 dan 65535.');
        }

        $publicPath = $this->projectPath.'/public';
        $router = $this->projectPath.'/vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php';
        if (! is_file($publicPath.'/index.php') || ! is_file($router)) {
            throw new RuntimeException('Document root atau router Laravel tidak ditemukan. Jalankan composer install pada proyek ini terlebih dahulu.');
        }

        // Windows may allow a second SO_REUSEADDR bind. Check a listener first.
        $connection = @stream_socket_client('tcp://127.0.0.1:'.$port, $errorNumber, $errorMessage, 0.2);
        if ($connection !== false) {
            fclose($connection);
            throw new RuntimeException("Port {$port} sudah digunakan. Hentikan server lama sendiri, atau pilih --port lain. Tidak ada proses yang dihentikan otomatis.");
        }

        $listener = @stream_socket_server('tcp://127.0.0.1:'.$port, $errorNumber, $errorMessage);
        if ($listener === false) {
            throw new RuntimeException("Port {$port} sudah digunakan atau tidak dapat dibuka. Hentikan server lama sendiri, atau pilih --port lain. Tidak ada proses yang dihentikan otomatis.");
        }
        fclose($listener);

        $prefix = [$this->phpBinary, ...$this->phpArguments];
        $initial = $this->probe($prefix);
        if (! ($initial['loaded'] ?? false)) {
            $prefix = [...$prefix, '-d', 'zend_extension=opcache'];
        }

        foreach (['opcache.enable=1', 'opcache.enable_cli=1', 'opcache.validate_timestamps=1', 'opcache.revalidate_freq=0'] as $setting) {
            $prefix = [...$prefix, '-d', $setting];
        }

        $opcache = $this->probe($prefix);
        if (! ($opcache['active'] ?? false) || ($opcache['validate_timestamps'] ?? null) !== '1' || ($opcache['revalidate_freq'] ?? null) !== '0') {
            throw new RuntimeException('OPcache tidak tersedia atau tidak dapat diaktifkan pada PHP ini. Pastikan ekstensi OPcache terpasang dan extension_dir benar. Periksa php --ini dan php -i. Konfigurasi global tidak diubah.');
        }

        return [
            'port' => $port,
            'command' => [...$prefix, '-S', '127.0.0.1:'.$port, '-t', $publicPath, $router],
            'cwd' => $publicPath,
            'opcache' => $opcache,
        ];
    }

    private function probe(array $prefix): array
    {
        $code = <<<'PHP'
echo json_encode([
    'loaded' => extension_loaded('Zend OPcache'),
    'active' => function_exists('opcache_get_status') && (opcache_get_status(false)['opcache_enabled'] ?? false),
    'validate_timestamps' => ini_get('opcache.validate_timestamps'),
    'revalidate_freq' => ini_get('opcache.revalidate_freq'),
]);
PHP;
        $process = new Process([...$prefix, '-r', $code]);
        $process->setTimeout(15)->run();

        // Never print process environment, credentials, or unrelated PHP ini values.
        $result = json_decode(trim($process->getOutput()), true);

        return $process->isSuccessful() && is_array($result) ? $result : [];
    }
}
