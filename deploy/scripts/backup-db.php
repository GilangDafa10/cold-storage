<?php

// CLI entry point for the daily PostgreSQL archive. The database password is
// passed to libpq through the child environment, never in process arguments.
use Illuminate\Foundation\Bootstrap\LoadConfiguration;
use Illuminate\Foundation\Bootstrap\LoadEnvironmentVariables;
use Illuminate\Support\ConfigurationUrlParser;
use Symfony\Component\Process\Process;

$root = getenv('APP_DIR') ?: dirname(__DIR__, 2);
require $root.'/vendor/autoload.php';
$app = require $root.'/bootstrap/app.php';
(new LoadEnvironmentVariables)->bootstrap($app);
(new LoadConfiguration)->bootstrap($app);
$config = $app['config'];
$connection = (new ConfigurationUrlParser)->parseConfiguration(
    $config->get('database.connections.'.$config->get('database.default'))
);
if ($connection['driver'] !== 'pgsql') {
    throw new RuntimeException('Backup ini memerlukan koneksi PostgreSQL.');
}

$env = [
    'PGHOST' => $connection['host'], 'PGPORT' => (string) $connection['port'],
    'PGDATABASE' => $connection['database'], 'PGUSER' => $connection['username'],
    'PGPASSWORD' => $connection['password'], 'PGSSLMODE' => $connection['sslmode'] ?? 'prefer',
];
$process = new Process(['pg_dump', '--format=custom', '--no-owner', '--no-acl'], $root, $env);
$process->setTimeout(3600);
$process->start();
foreach ($process->getIterator() as $type => $chunk) {
    fwrite($type === Process::OUT ? STDOUT : STDERR, $chunk);
}
exit($process->getExitCode() ?? 1);
