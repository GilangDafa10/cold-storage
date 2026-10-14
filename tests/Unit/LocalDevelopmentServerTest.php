<?php

namespace Tests\Unit;

use App\Support\LocalDevelopmentServer;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Symfony\Component\Process\Process;

class LocalDevelopmentServerTest extends TestCase
{
    private string $fixture;

    private ?Process $server = null;

    protected function setUp(): void
    {
        parent::setUp();

        $this->fixture = sys_get_temp_dir().'/cold-storage-opcache-'.bin2hex(random_bytes(8));
        mkdir($this->fixture.'/public', 0777, true);
        mkdir($this->fixture.'/vendor/laravel/framework/src/Illuminate/Foundation/resources', 0777, true);
        copy(dirname(__DIR__, 2).'/vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php', $this->fixture.'/vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php');
        file_put_contents($this->fixture.'/public/value.php', '<?php return "before";');
        touch($this->fixture.'/public/value.php', time() - 10);
        file_put_contents($this->fixture.'/public/index.php', <<<'PHP'
<?php
header('Content-Type: application/json');
$value = require __DIR__.'/value.php';
echo json_encode([
    'sapi' => PHP_SAPI,
    'active' => opcache_get_status(false)['opcache_enabled'] ?? false,
    'validate_timestamps' => ini_get('opcache.validate_timestamps'),
    'revalidate_freq' => ini_get('opcache.revalidate_freq'),
    'value' => $value,
    'cached' => opcache_is_script_cached(__DIR__.'/value.php'),
]);
PHP);
    }

    protected function tearDown(): void
    {
        $this->server?->stop(0);

        foreach (['public/index.php', 'public/value.php', 'vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php'] as $file) {
            unlink($this->fixture.'/'.$file);
        }

        foreach (['public', 'vendor/laravel/framework/src/Illuminate/Foundation/resources', 'vendor/laravel/framework/src/Illuminate/Foundation', 'vendor/laravel/framework/src/Illuminate', 'vendor/laravel/framework/src', 'vendor/laravel/framework', 'vendor/laravel', 'vendor', ''] as $directory) {
            rmdir($this->fixture.'/'.$directory);
        }

        parent::tearDown();
    }

    public function test_default_options_and_explicit_port(): void
    {
        $this->assertSame(['port' => 8000, 'check' => false, 'help' => false], LocalDevelopmentServer::parseOptions([]));
        $this->assertSame(8010, LocalDevelopmentServer::parseOptions(['--port=8010'])['port']);
        $this->assertSame(8011, LocalDevelopmentServer::parseOptions(['--port', '8011'])['port']);
        $this->assertTrue(LocalDevelopmentServer::parseOptions(['--check'])['check']);
        $this->assertTrue(LocalDevelopmentServer::parseOptions(['--help'])['help']);
    }

    #[DataProvider('invalidOptions')]
    public function test_rejects_invalid_or_unsafe_options(array $arguments): void
    {
        $this->expectException(InvalidArgumentException::class);
        LocalDevelopmentServer::parseOptions($arguments);
    }

    public static function invalidOptions(): array
    {
        return array_map(fn (array $arguments): array => [$arguments], [
            ['--host=0.0.0.0'], ['--port'], ['--port=abc'], ['--port=0'],
            ['--port=1023'], ['--port=65536'], ['--port=8000;whoami'],
            ['--port=8000', '--port=8010'], ['--unknown'], ['8000'],
        ]);
    }

    public function test_prepared_command_targets_the_http_worker_and_laravel_router(): void
    {
        $plan = $this->prepareAvailableOpcache(new LocalDevelopmentServer($this->fixture));
        $command = $plan['command'];

        $this->assertSame(PHP_BINARY, $command[0]);
        $this->assertContains('opcache.enable=1', $command);
        $this->assertContains('opcache.enable_cli=1', $command);
        $this->assertContains('opcache.validate_timestamps=1', $command);
        $this->assertContains('opcache.revalidate_freq=0', $command);
        $this->assertContains('-S', $command);
        $this->assertContains('127.0.0.1:'.$plan['port'], $command);
        $this->assertSame($this->fixture.'/public', $plan['cwd']);
        $this->assertSame($this->fixture.'/vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php', end($command));
        $this->assertTrue($plan['opcache']['active']);
    }

    public function test_an_already_loaded_extension_is_not_loaded_twice(): void
    {
        $plan = $this->prepareAvailableOpcache(new LocalDevelopmentServer($this->fixture, PHP_BINARY, ['-d', 'zend_extension=opcache']));

        $this->assertSame(1, count(array_filter($plan['command'], fn (string $argument): bool => $argument === 'zend_extension=opcache')));
        $this->assertTrue($plan['opcache']['active']);
    }

    public function test_missing_opcache_fails_without_starting_a_server(): void
    {
        $launcher = new LocalDevelopmentServer($this->fixture, PHP_BINARY, ['-n', '-d', 'extension_dir='.$this->fixture.'/unavailable-extensions']);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('OPcache tidak tersedia');
        $launcher->prepare($this->freePort());
    }

    public function test_occupied_port_is_rejected_and_the_existing_listener_is_preserved(): void
    {
        $listener = stream_socket_server('tcp://127.0.0.1:0', $errorNumber, $errorMessage);
        $this->assertIsResource($listener);
        $port = (int) substr(strrchr(stream_socket_get_name($listener, false), ':'), 1);

        try {
            (new LocalDevelopmentServer($this->fixture))->prepare($port);
            $this->fail('An occupied port must not be reused or silently changed.');
        } catch (RuntimeException $error) {
            $this->assertStringContainsString('sudah digunakan', $error->getMessage());
            $this->assertIsResource($listener);
        } finally {
            fclose($listener);
        }
    }

    public function test_http_worker_has_opcache_and_observes_file_changes(): void
    {
        $plan = $this->prepareAvailableOpcache(new LocalDevelopmentServer($this->fixture));
        $this->server = new Process($plan['command'], $plan['cwd'], ['PHP_CLI_SERVER_WORKERS' => false]);
        $this->server->setTimeout(null)->start();
        $url = 'http://127.0.0.1:'.$plan['port'].'/fixture';

        $body = false;
        $deadline = microtime(true) + 10;
        while ($body === false && microtime(true) < $deadline) {
            $body = @file_get_contents($url, false, stream_context_create(['http' => ['timeout' => 1]]));
            if ($body === false) {
                usleep(50000);
            }
        }
        $this->assertNotFalse($body, $this->server->getErrorOutput());
        $before = json_decode($body, true, flags: JSON_THROW_ON_ERROR);
        $this->assertSame('cli-server', $before['sapi']);
        $this->assertTrue($before['active']);
        $this->assertSame('1', $before['validate_timestamps']);
        $this->assertSame('0', $before['revalidate_freq']);
        $this->assertSame('before', $before['value']);
        $this->assertTrue($before['cached']);

        // A changed mtime is required; filesystem timestamps have second precision.
        usleep(1100000);
        file_put_contents($this->fixture.'/public/value.php', '<?php return "after";');
        $after = json_decode(file_get_contents($url), true, flags: JSON_THROW_ON_ERROR);
        $this->assertSame('after', $after['value']);
    }

    private function prepareAvailableOpcache(LocalDevelopmentServer $launcher): array
    {
        try {
            return $launcher->prepare($this->freePort());
        } catch (RuntimeException $error) {
            if (! str_contains($error->getMessage(), 'OPcache tidak tersedia')) {
                throw $error;
            }

            // The optional dev launcher must not make OPcache an app dependency.
            $this->markTestSkipped('Tes proses OPcache memerlukan ekstensi OPcache pada PHP pengujian.');
        }
    }

    private function freePort(): int
    {
        $listener = stream_socket_server('tcp://127.0.0.1:0', $errorNumber, $errorMessage);
        $this->assertIsResource($listener);
        $port = (int) substr(strrchr(stream_socket_get_name($listener, false), ':'), 1);
        fclose($listener);

        return $port;
    }
}
