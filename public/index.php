<?php

use Illuminate\Foundation\Application;
use Illuminate\Http\Request;

define('LARAVEL_START', microtime(true));

// Determine if the application is in maintenance mode...
if (file_exists($maintenance = __DIR__.'/../storage/framework/maintenance.php')) {
    require $maintenance;
}

// Register the Composer autoloader...
require __DIR__.'/../vendor/autoload.php';

// PHP's built-in server (used to run this app via `php artisan serve`) sets
// SCRIPT_NAME to the requested URI itself rather than to this script's own
// path whenever a route falls through to the router script. Symfony's
// Request then mistakes that URI for a sub-directory install and strips it
// out of the routable path info, so any URL prefix (see AppServiceProvider)
// silently gets stripped before routing ever sees it. Force it back to the
// real script path so base-URL detection matches how php-fpm/nginx would
// report it.
$_SERVER['SCRIPT_NAME'] = '/index.php';
$_SERVER['PHP_SELF'] = '/index.php';

// Bootstrap Laravel and handle the request...
/** @var Application $app */
$app = require_once __DIR__.'/../bootstrap/app.php';

$app->handleRequest(Request::capture());
