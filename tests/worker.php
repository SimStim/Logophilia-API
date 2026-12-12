<?php

declare(strict_types=1);

use App\Config;
use App\Controllers\DownloadController;
use App\Controllers\FreeLootController;
use App\Http\Request;
use App\Middleware\RateLimitMiddleware;

require_once __DIR__ . '/support.php';

// Test fixture workers run in their own PHP process, spawned by tests/run.php.
// The scratch directory must match the one used there.
$base = sys_get_temp_dir() . '/logophilia-tests';
$config = test_config($base);

$mode = $argv[1] ?? '';
switch ($mode) {
    case 'download':
        // Optional third arg 'app': mark the client, so the count lands on
        // the app channel sidecar instead of the website one.
        if (($argv[3] ?? '') === 'app') {
            $_SERVER['HTTP_X_CLIENT'] = Config::APP_CLIENT_MARKER;
        }
        $_SERVER['REQUEST_METHOD'] = 'GET';
        $_GET['fileName'] = $argv[2] ?? '';
        echo DownloadController::processDownload(Request::fromGlobals(), $config) ? 'SENT' : 'BLOCKED';
        break;
    case 'list':
        $_SERVER['REQUEST_METHOD'] = 'GET';
        FreeLootController::processFreeLoot(Request::fromGlobals(), $config);
        break;
    case 'limit':
        $_SERVER['REQUEST_METHOD'] = 'POST';
        $_SERVER['REQUEST_URI'] = $argv[2] ?? '/contact';
        $_SERVER['REMOTE_ADDR'] = $argv[3] ?? '203.0.113.7';
        try {
            (new RateLimitMiddleware($config))->handle(Request::fromGlobals(), testing: true);
            echo 'PASS';
        } catch (Throwable) {
            echo 'LIMITED';
        }
        break;
}
