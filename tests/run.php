<?php

declare(strict_types=1);

use App\Controllers\NewsletterController;
use App\Http\Request;
use App\Middleware\RateLimitMiddleware;

require_once __DIR__ . '/support.php';

// Process-level tests only: everything that needs a second PHP process
// (concurrency) or a real DNS lookup. Controller-and-middleware behaviour lives
// in tests/Unit and runs under PHPUnit. All state lives in a scratch directory
// outside the repository; no mail is ever sent.
//
// Output uses GitHub Actions workflow commands: each section is a ::group::
// collapsible block, every failed check emits an ::error:: annotation, and the
// summary is a ::notice::. The exit code is the number of failed tests.

ini_set('display_errors', 'stderr');
// CLI has no real HTTP headers, so header() calls warn once output exists; silence those.
error_reporting(E_ALL & ~E_WARNING);

$base = sys_get_temp_dir() . '/logophilia-tests';
exec('rm -rf ' . escapeshellarg($base));
mkdir($base . '/downloads', 0777, true);
$config = test_config($base);
$downloads = $config->downloads;

$pass = 0;
$failures = [];

// Escapes a string for use in a GitHub Actions workflow command message.
function esc(string $s): string
{
    return str_replace(['%', "\r", "\n"], ['%25', '%0D', '%0A'], $s);
}

// Opens a collapsible log group, closing the previous one.
function section(string $title): void
{
    static $open = false;
    if ($open) echo "::endgroup::\n";
    $open = true;
    echo '::group::' . esc($title) . "\n";
}

function check(string $name, bool $condition): void
{
    global $pass, $failures;
    if ($condition) {
        $pass++;
        echo "  ok  $name\n";
    } else {
        $failures[] = $name;
        echo '::error::' . esc($name) . "\n";
    }
}

function captured(callable $fn): array
{
    ob_start();
    $result = $fn();
    return [$result, ob_get_clean()];
}

// Runs $count worker processes in parallel and returns their combined output.
function spawn_workers(int $count, array $args): string
{
    $outFile = tempnam(sys_get_temp_dir(), 'loot-out-');
    $worker = escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/worker.php');
    $jobs = [];
    for ($i = 0; $i < $count; $i++) {
        $jobs[] = '(' . $worker . ' ' . implode(' ', array_map('escapeshellarg', $args))
            . ' >> ' . escapeshellarg($outFile) . ' 2>/dev/null) &';
    }
    shell_exec(implode(' ', $jobs) . ' wait');
    $raw = (string) file_get_contents($outFile);
    unlink($outFile);
    return $raw;
}

// ---------- download counter under concurrency ----------
section('download counter under concurrency');
file_put_contents($downloads . 'Loot One.epub', 'A');

file_put_contents($downloads . 'Loot One.epub.web.sent', '41');
$raw = spawn_workers(20, ['download', 'Loot One.epub']);
check('20 concurrent web downloads add exactly 20 (41 -> 61)',
    substr_count($raw, 'SENT') === 20 && file_get_contents($downloads . 'Loot One.epub.web.sent') === '61');

file_put_contents($downloads . 'Loot One.epub.app.sent', '41');
$raw = spawn_workers(20, ['download', 'Loot One.epub', 'app']);
check('20 concurrent app downloads add exactly 20 (41 -> 61)',
    substr_count($raw, 'SENT') === 20 && file_get_contents($downloads . 'Loot One.epub.app.sent') === '61');

// ---------- hash creation under concurrency ----------
section('hash creation under concurrency');
file_put_contents($downloads . 'Loot Three.epub', 'C');
$raw = spawn_workers(20, ['list']);
check('20 concurrent listers produce the correct hash',
    file_get_contents($downloads . 'Loot Three.epub.hash') === hash('sha256', 'C'));
check('no temp files left behind', glob($downloads . '.*.tmp') === []);

// ---------- rate limiter under concurrency ----------
section('rate limiter under concurrency');
$raw = spawn_workers(20, ['limit', '/contact', '198.51.100.50']);
check('20 concurrent posts: exactly 4 admitted',
    substr_count($raw, 'PASS') === 4 && substr_count($raw, 'LIMITED') === 16);

// ---------- verifyEmail: real DNS, no mail ----------
section('verifyEmail domain check');
$_SERVER['REQUEST_METHOD'] = 'POST';
$_POST = ['email' => 'reader@nonexistent-abc.example', 'consent' => 'yes'];
[$result, $out] = captured(fn() => NewsletterController::processNewsletter(Request::fromGlobals(), $config));
check('clean email proceeds to domain check', $result === false && str_contains($out, 'DOMAIN COULD NOT BE FOUND'));
unset($_POST);

// ---------- summary ----------
echo "::endgroup::\n";
echo '::notice::' . esc("$pass checks passed, " . count($failures) . ' failed') . "\n";
if ($failures !== []) {
    // Exit codes are taken mod 256, so cap the count.
    exit(min(count($failures), 255));
}
exec('rm -rf ' . escapeshellarg($base));
