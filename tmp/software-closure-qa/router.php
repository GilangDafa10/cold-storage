<?php

// Temporary, loopback-only QA with a new SQLite memory database per request.
if (! in_array($_SERVER['REQUEST_METHOD'], ['GET', 'HEAD'], true)) {
    http_response_code(405);

    return;
}

$workspace = dirname(__DIR__, 2);
$public = realpath($workspace.'/public');
$path = rawurldecode(parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH));
$assetPath = str_starts_with($path, '/cold-storage/') ? substr($path, strlen('/cold-storage')) : $path;
$asset = realpath($public.$assetPath);
if ($asset && str_starts_with($asset, $public.DIRECTORY_SEPARATOR) && is_file($asset)) {
    $type = match (strtolower(pathinfo($asset, PATHINFO_EXTENSION))) {
        'css' => 'text/css',
        'js' => 'application/javascript',
        'woff2' => 'font/woff2',
        'woff' => 'font/woff',
        'svg' => 'image/svg+xml',
        'png' => 'image/png',
        'jpg', 'jpeg' => 'image/jpeg',
        default => null,
    };
    if ($type) {
        header('Content-Type: '.$type);
        readfile($asset);

        return;
    }
}

require $workspace.'/vendor/autoload.php';
$app = require $workspace.'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if (! $app->environment('testing') || config('database.default') !== 'sqlite' || config('database.connections.sqlite.database') !== ':memory:') {
    throw new RuntimeException('QA requires testing and SQLite :memory:.');
}

Illuminate\Support\Facades\Artisan::call('migrate', ['--force' => true]);
$role = App\UserRole::tryFrom($_GET['qa_role'] ?? 'supervisor') ?? App\UserRole::SUPERVISOR;
$user = App\Models\User::factory()->create(['name' => 'QA SOFTWARE', 'role' => $role]);
Illuminate\Support\Facades\Auth::guard('web')->setUser($user);
$kernel = $app->make(Illuminate\Contracts\Http\Kernel::class);
$request = Illuminate\Http\Request::capture();
$response = $kernel->handle($request);
$response->send();
$kernel->terminate($request, $response);
