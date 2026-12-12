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

use App\Config;
use App\Controllers\ContactController;
use App\Controllers\DownloadController;
use App\Controllers\FreeLootController;
use App\Controllers\GreetingController;
use App\Controllers\NewsletterController;
use App\Controllers\SubmissionController;
use App\Http\Request;
use App\Http\Responder;
use App\Http\Result;
use App\Middleware\AuthMiddleware;
use App\Middleware\CorsMiddleware;
use App\Middleware\RateLimitMiddleware;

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

// One object for every runtime value: paths, API keys, limits and recipients.
try {
    $config = Config::fromEnvironment(root: __DIR__ . "/..");
} catch (RuntimeException $e) {
    Responder::terminate(Result::json([
        'status' => 'error',
        'message' => strtoupper(string: $e->getMessage()),
    ], 500));
}

$request = Request::fromGlobals();

new CorsMiddleware($config)->handle($request);
new AuthMiddleware($config)->handle($request);
new RateLimitMiddleware($config)->handle($request);

switch ($request->route()) {
    case "/":
        return GreetingController::processGreeting($request, $config);
    case "/freeloot":
        return FreeLootController::processFreeLoot($request, $config);
    case "/download":
        return DownloadController::processDownload($request, $config);
    case "/contact":
        return ContactController::processContact($request, $config);
    case "/newsletter":
        return NewsletterController::processNewsletter($request, $config);
    case "/submission":
        return SubmissionController::processSubmission($request, $config);
    default:
        return Responder::send(Result::json([
            'message' => strtoupper(string: 'Route not defined.'),
            'status' => 'error'
        ], 404));
}
