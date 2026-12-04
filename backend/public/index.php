<?php

use Illuminate\Foundation\Application;
use Illuminate\Http\Request;

// PHP can discard excess multipart files before the framework sees the request.
$startupError = error_get_last();
$multipartRejected = $startupError !== null && $startupError['line'] === 0;

define('LARAVEL_START', microtime(true));

// Determine if the application is in maintenance mode...
if (file_exists($maintenance = __DIR__.'/../storage/framework/maintenance.php')) {
    require $maintenance;
}

// Register the Composer autoloader...
require __DIR__.'/../vendor/autoload.php';

// Bootstrap Laravel and handle the request...
/** @var Application $app */
$app = require_once __DIR__.'/../bootstrap/app.php';

$request = Request::capture();
$request->attributes->set('multipart_rejected', $multipartRejected);
$request->attributes->set('single_upload_configured', (int) ini_get('max_file_uploads') === 1);
$app->handleRequest($request);
