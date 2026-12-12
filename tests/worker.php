<?php

declare(strict_types=1);

use App\Controllers\DownloadController;
use App\Controllers\FreeLootController;
use App\Middleware\CorsMiddleware;
use App\Middleware\RateLimitMiddleware;

require_once __DIR__ . '/../vendor/autoload.php';

// Test fixture workers run in their own PHP process, spawned by tests/run.php.
// The scratch directory must match the one used there.
$base = sys_get_temp_dir() . '/logophilia-tests';
define('DOWNLOADS', $base . '/downloads/');
define('UPLOADS', $base . '/uploads/');
define('RATELIMITS', $base . '/ratelimit/');

$mode = $argv[1] ?? '';
switch ($mode) {
    case 'download':
        // Optional third arg 'app': mark the client, so the count lands on
        // the app channel sidecar instead of the website one.
        if (($argv[3] ?? '') === 'app') {
            $_SERVER['HTTP_X_CLIENT'] = CorsMiddleware::APP_CLIENT_MARKER;
        }
        $_GET['fileName'] = $argv[2] ?? '';
        echo DownloadController::processDownload('GET') ? 'SENT' : 'BLOCKED';
        break;
    case 'list':
        FreeLootController::processFreeLoot('GET');
        break;
    case 'limit':
        $_SERVER['REQUEST_METHOD'] = 'POST';
        $_SERVER['REQUEST_URI'] = $argv[2] ?? '/contact';
        $_SERVER['REMOTE_ADDR'] = $argv[3] ?? '203.0.113.7';
        try {
            (new RateLimitMiddleware())->handle(testing: true);
            echo 'PASS';
        } catch (Throwable) {
            echo 'LIMITED';
        }
        break;
}
