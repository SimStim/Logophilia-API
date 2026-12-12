<?php

declare(strict_types=1);

// Friendly failure page for PHP 8.0-8.4. This file uses named arguments, which
// need PHP 8.0, and PHP parses the whole file before running it, so older
// versions fail with a parse error instead of reaching this line. The actual
// enforcement is Composer's generated platform_check.php inside vendor/autoload.php.
if (PHP_VERSION_ID < 80500) {
    http_response_code(response_code: 500);
    exit("PHP 8.5 or newer is required.");
}

// Composer PSR-4 autoloading for App\ classes under src/.
require_once __DIR__ . "/../vendor/autoload.php";

use App\Controllers\ContactController;
use App\Controllers\DownloadController;
use App\Controllers\FreeLootController;
use App\Controllers\GreetingController;
use App\Controllers\NewsletterController;
use App\Controllers\SubmissionController;
use App\Http\Responder;
use App\Http\Result;
use App\Middleware\AuthMiddleware;
use App\Middleware\CorsMiddleware;
use App\Middleware\RateLimitMiddleware;

// Fail closed if the storage roots are missing: realpath() returns false, and
// appending "/" would silently turn the root into "/".
$downloads = realpath(path: __DIR__ . "/../downloads/");
$uploads = realpath(path: __DIR__ . "/../uploads/");
if ($downloads === false || !is_dir($downloads) || $uploads === false || !is_dir($uploads)) {
    Responder::terminate(Result::json([
        'status' => 'error',
        'message' => strtoupper(string: 'Required storage directories are missing.'),
    ], 500));
}
define(constant_name: "DOWNLOADS", value: $downloads . "/");
define(constant_name: "UPLOADS", value: $uploads . "/");
const RATELIMITS = __DIR__ . "/../ratelimits/";

// The secrets are read directly from .env (INI format, no packages).
// They go into $_ENV only, never into $_SERVER, so they can never collide with
// the HTTP_X_API_KEY header slot that AuthMiddleware reads the provided key from.
$env = parse_ini_file(filename: __DIR__ . "/../.env") ?: [];
foreach (["HTTP_X_API_KEY", "API_APP_KEYS"] as $secret) {
    if (!empty($env[$secret])) {
        $_ENV[$secret] = $env[$secret];
    }
}

// Log unexpected failures and return JSON instead of a PHP error page.
set_exception_handler(function (Throwable $e): void {
    error_log(sprintf(
        "Unhandled %s on %s %s: %s in %s:%d\n%s",
        $e::class,
        $_SERVER['REQUEST_METHOD'] ?? '?',
        $_SERVER['REQUEST_URI'] ?? '?',
        $e->getMessage(),
        $e->getFile(),
        $e->getLine(),
        $e->getTraceAsString()
    ));
    if (!headers_sent()) {
        Responder::send(Result::json([
            'status' => 'error',
            'message' => strtoupper(string: 'An unexpected error occurred.')
        ], 500));
    }
});

new CorsMiddleware()->handle();
new AuthMiddleware()->handle();
new RateLimitMiddleware()->handle();

$method = $_SERVER['REQUEST_METHOD'];
$requestUri = $_SERVER['REQUEST_URI'];
$route = explode(separator: '?', string: $requestUri)[0];

switch ($route) {
    case "/":
        return GreetingController::processGreeting($method);
    case "/freeloot":
        return FreeLootController::processFreeLoot($method);
    case "/download":
        return DownloadController::processDownload($method);
    case "/contact":
        return ContactController::processContact($method);
    case "/newsletter":
        return NewsletterController::processNewsletter($method);
    case "/submission":
        return SubmissionController::processSubmission($method);
    default:
        return Responder::send(Result::json([
            'message' => strtoupper(string: 'Route not defined.'),
            'status' => 'error'
        ], 404));
}
