<?php

declare(strict_types=1);

use App\Config;
use App\Controllers\DownloadController;
use App\Controllers\FreeLootController;
use App\Controllers\GreetingController;
use App\Controllers\NewsletterController;
use App\Controllers\SubmissionController;
use App\Http\Request;
use App\Middleware\AuthMiddleware;
use App\Middleware\CorsMiddleware;
use App\Middleware\RateLimitMiddleware;

require_once __DIR__ . '/support.php';

// Test suite for the Logophilia API. Run with: php tests/run.php
// Covers the empty manifest, the input guard and download counter, list
// filtering and atomic hash creation, the rate limiter, the email CRLF guard,
// the API key check, the CORS native-client marker, and the stale-app-key
// rotation handshake. All
// state lives in a scratch directory outside the repository. No mail is ever
// sent: the email tests stop at the CRLF guard or at an unresolvable domain,
// before mail().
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
mkdir($base . '/outside', 0777, true);
$config = test_config($base);
$downloads = $config->downloads;
$ratelimits = $config->ratelimits;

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

// Download and newsletter tests exercise the controllers, because the services
// now return a Result and never emit headers or bodies themselves.
$download = function (string $fileName) use ($config): array {
    return captured(function () use ($fileName, $config): bool {
        $_GET['fileName'] = $fileName;
        return DownloadController::processDownload(Request::fromGlobals(), $config);
    });
};

$newsletter = function (string $email, string $consent) use ($config): array {
    return captured(function () use ($email, $consent, $config): bool {
        $_SERVER['REQUEST_METHOD'] = 'POST';
        $_POST = ['email' => $email, 'consent' => $consent];
        return NewsletterController::processNewsletter(Request::fromGlobals(), $config);
    });
};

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

// ---------- sendFileList: empty manifest ----------
// Runs first, while the scratch download dir is still empty.
section('sendFileList empty manifest');
[$result, $out] = captured(fn() => FreeLootController::processFreeLoot(Request::fromGlobals(), $config));
$json = json_decode($out, true);
check('empty manifest is a success with an empty list',
    $result === true
    && ($json['status'] ?? '') === 'success'
    && ($json['freeloot'] ?? null) === []);

// ---------- sendFile: input guard and download counter ----------
section('sendFile guard + counter');
file_put_contents($downloads . 'Loot One.epub', 'A');
file_put_contents($downloads . 'Loot One.epub.hash', 'stale');
touch($downloads . 'Loot One.epub.hash', time() - 86400);
file_put_contents($downloads . 'Loot Two.pdf', 'B');
file_put_contents($downloads . 'Loot Two.pdf.hash', 'fresh-correct');
touch($downloads . 'Loot Two.pdf', time() - 10);
file_put_contents($downloads . '.hidden', 'x');
// Counters are per channel: .web.sent (website) and .app.sent (app). A
// legacy ".sent" sidecar is seeded too: it must stay hidden and uncounted.
file_put_contents($downloads . 'Loot Two.pdf.sent', '7');
file_put_contents($downloads . 'Loot Two.pdf.web.sent', '7');
file_put_contents($base . '/outside/secret.txt', 'SECRET');
symlink($base . '/outside/secret.txt', $downloads . 'Evil.epub');

[$result, $out] = $download('Loot One.epub');
check('serves a listed file', $result === true && $out === 'A');
check('download counter created with 1', file_get_contents($downloads . 'Loot One.epub.web.sent') === '1');

[$result, $out] = $download('../outside/secret.txt');
check('blocks ../ traversal', $result === false && str_contains($out, 'FILE NOT FOUND'));
[$result, $out] = $download('Loot One.epub.hash');
check('blocks .hash files', $result === false && str_contains($out, 'FILE NOT FOUND'));
[$result, $out] = $download('Loot Two.pdf.sent');
check('blocks .sent files', $result === false && str_contains($out, 'FILE NOT FOUND'));
[$result, $out] = $download('Loot Two.pdf.web.sent');
check('blocks .web.sent sidecars', $result === false && str_contains($out, 'FILE NOT FOUND'));
[$result, $out] = $download('Loot Two.pdf.app.sent');
check('blocks .app.sent sidecars', $result === false && str_contains($out, 'FILE NOT FOUND'));
[$result, $out] = $download('.hidden');
check('blocks dotfiles', $result === false && str_contains($out, 'FILE NOT FOUND'));
[$result, $out] = $download('');
check('blocks empty name', $result === false && str_contains($out, 'FILE NOT FOUND'));
[$result, $out] = $download('Evil.epub');
check('blocks symlink escaping the download dir', $result === false && str_contains($out, 'FILE NOT FOUND'));

[$result, $out] = $download('sub/../Loot One.epub');
check('canonicalizes sub/../ to the same file', $result === true && $out === 'A');
check('counter only counts successful sends', file_get_contents($downloads . 'Loot One.epub.web.sent') === '2');

// The app channel counts into its own sidecar: a marked native client is an
// app sync, and its downloads never touch the website counter.
$_SERVER['HTTP_X_CLIENT'] = Config::APP_CLIENT_MARKER;
[$result, $out] = $download('Loot One.epub');
check('marked client counts on the app channel',
    $result === true && $out === 'A' && file_get_contents($downloads . 'Loot One.epub.app.sent') === '1');
check('app download leaves the web counter untouched',
    file_get_contents($downloads . 'Loot One.epub.web.sent') === '2');
unset($_SERVER['HTTP_X_CLIENT']);

// ---------- sendFile counter under concurrency ----------
section('sendFile counter under concurrency');
file_put_contents($downloads . 'Loot One.epub.web.sent', '41');
$raw = spawn_workers(20, ['download', 'Loot One.epub']);
check('20 concurrent web downloads add exactly 20 (41 -> 61)',
    substr_count($raw, 'SENT') === 20 && file_get_contents($downloads . 'Loot One.epub.web.sent') === '61');

file_put_contents($downloads . 'Loot One.epub.app.sent', '41');
$raw = spawn_workers(20, ['download', 'Loot One.epub', 'app']);
check('20 concurrent app downloads add exactly 20 (41 -> 61)',
    substr_count($raw, 'SENT') === 20 && file_get_contents($downloads . 'Loot One.epub.app.sent') === '61');

// ---------- sendFileList: filtering and hashing ----------
section('sendFileList filtering + hashing');
[$result, $out] = captured(fn() => FreeLootController::processFreeLoot(Request::fromGlobals(), $config));
$json = json_decode($out, true);
$sha256ByName = array_column(array: $json['freeloot'] ?? [], column_key: 'sha256', index_key: 'name');
check('lists only the two loot files', $result === true
    && array_keys($sha256ByName) === ['Loot One.epub', 'Loot Two.pdf']);
check('reports correct sha256', $sha256ByName['Loot One.epub'] === hash('sha256', 'A'));
check('stale hash regenerated', file_get_contents($downloads . 'Loot One.epub.hash') === hash('sha256', 'A'));
check('fresh hash left untouched', file_get_contents($downloads . 'Loot Two.pdf.hash') === 'fresh-correct');

// ---------- sendFileList: atomic hash creation under concurrency ----------
section('sendFileList hash creation under concurrency');
file_put_contents($downloads . 'Loot Three.epub', 'C');
$raw = spawn_workers(20, ['list']);
check('20 concurrent listers produce the correct hash',
    file_get_contents($downloads . 'Loot Three.epub.hash') === hash('sha256', 'C'));
check('no temp files left behind', glob($downloads . '.*.tmp') === []);

// ---------- RateLimitMiddleware ----------
section('RateLimitMiddleware');
$_SERVER['REQUEST_METHOD'] = 'POST';
$_SERVER['REQUEST_URI'] = '/contact';
$_SERVER['REMOTE_ADDR'] = '203.0.113.7';
$limited = fn(): array => captured(function () use ($config) {
    try {
        (new RateLimitMiddleware($config))->handle(Request::fromGlobals(), testing: true);
        return true;
    } catch (Throwable) {
        return false;
    }
});

$ok = true;
for ($i = 0; $i < 4; $i++) {
    [$r] = $limited();
    $ok = $ok && $r === true;
}
check('allows 4 sequential posts', $ok);
[$r, $body] = $limited();
check('blocks the 5th post with 429 JSON', $r === false && str_contains($body, 'TOO MANY REQUESTS'));
check('counter file holds "start 4"',
    (bool) preg_match('/^\d+ 4$/', (string) file_get_contents($ratelimits . md5(string: '203.0.113.7:/contact'))));

$_SERVER['REQUEST_URI'] = '/newsletter';
[$r] = $limited();
check('other route not limited for same ip', $r === true);
$_SERVER['REQUEST_URI'] = '/contact';
$_SERVER['REMOTE_ADDR'] = '198.51.100.9';
[$r] = $limited();
check('other ip not limited for same route', $r === true);

$_SERVER['REMOTE_ADDR'] = '203.0.113.7';
file_put_contents($ratelimits . md5(string: '203.0.113.7:/contact'), (time() - 7200) . ' 4');
[$r] = $limited();
check('expired window resets the limit', $r === true);
check('expired counter restarts at 1',
    (bool) preg_match('/^\d+ 1$/', (string) file_get_contents($ratelimits . md5(string: '203.0.113.7:/contact'))));

$_SERVER['REQUEST_METHOD'] = 'GET';
$_SERVER['REQUEST_URI'] = '/download';
$_SERVER['REMOTE_ADDR'] = '198.51.100.77';
captured(fn() => (new RateLimitMiddleware($config))->handle(Request::fromGlobals(), testing: true));
check('GET requests are not counted', !is_file($ratelimits . md5(string: '198.51.100.77:/download')));

$raw = spawn_workers(20, ['limit', '/contact', '198.51.100.50']);
check('20 concurrent posts: exactly 4 admitted',
    substr_count($raw, 'PASS') === 4 && substr_count($raw, 'LIMITED') === 16);

// ---------- verifyEmail CRLF guard (via processNewsletter, no mail sent) ----------
section('verifyEmail CRLF guard');
[$result, $out] = $newsletter("x\r\nBcc: victim@evil.com", 'yes');
check('rejects CRLF injection before DNS/SMTP', $result === false && str_contains($out, 'INVALID CHARACTERS'));
[$result, $out] = $newsletter('reader@nonexistent-abc.example', 'yes');
check('clean email proceeds to domain check', $result === false && str_contains($out, 'DOMAIN COULD NOT BE FOUND'));

// ---------- array request values ----------
// PHP turns "email[]=x" into an array. The controllers must coerce that to an
// empty string instead of passing it to a string parameter (TypeError / 500).
section('array request values');
[$result, $out] = captured(function () use ($config): bool {
    $_SERVER['REQUEST_METHOD'] = 'POST';
    $_POST = ['email' => ['x'], 'consent' => ['y']];
    return NewsletterController::processNewsletter(Request::fromGlobals(), $config);
});
check('array email is rejected as invalid, not a fatal',
    $result === false && str_contains($out, 'A VALID EMAIL ADDRESS IS REQUIRED'));

[$result, $out] = captured(function () use ($config): bool {
    $_SERVER['REQUEST_METHOD'] = 'GET';
    $_GET = ['fileName' => ['x']];
    return DownloadController::processDownload(Request::fromGlobals(), $config);
});
check('array fileName is rejected as not found, not a fatal',
    $result === false && str_contains($out, 'FILE NOT FOUND'));

[$result, $out] = captured(function () use ($config): bool {
    $_SERVER['REQUEST_METHOD'] = 'POST';
    $_FILES = ['manuscript' => ['error' => [0], 'size' => [1], 'tmp_name' => ['/tmp'], 'name' => ['a.txt']]];
    return SubmissionController::processSubmission(Request::fromGlobals(), $config);
});
check('nested file upload is rejected as malformed',
    $result === false && str_contains($out, 'MALFORMED FILE UPLOAD'));
$_POST = [];
$_GET = [];
$_FILES = [];

// ---------- AuthMiddleware: expected key vs provided header slot ----------
section('AuthMiddleware');
$auth = fn(Config $cfg): array => captured(function () use ($cfg) {
    try {
        (new AuthMiddleware($cfg))->handle(Request::fromGlobals(), testing: true);
        return true;
    } catch (Throwable) {
        return false;
    }
});

$keyed = test_config_with_keys($config, 'valid-test-key');
$_SERVER['HTTP_X_API_KEY'] = 'valid-test-key';
[$result, $out] = $auth($keyed);
check('correct key authenticates', $result === true && $out === '');

$_SERVER['HTTP_X_API_KEY'] = 'wrong-test-key';
[$result, $out] = $auth($keyed);
check('wrong key gets 403', $result === false && str_contains($out, 'INVALID API KEY'));

unset($_SERVER['HTTP_X_API_KEY']);
[$result, $out] = $auth($keyed);
check('missing key gets 401', $result === false && str_contains($out, 'API KEY IS MISSING'));

$_SERVER['HTTP_X_API_KEY'] = '';
[$result, $out] = $auth($keyed);
check('empty key gets 401', $result === false && str_contains($out, 'API KEY IS MISSING'));

// A missing or empty website key (broken .env) must fail closed, never match.
$unkeyed = test_config_with_keys($config, '');
$_SERVER['HTTP_X_API_KEY'] = 'wrong-test-key';
[$result, $out] = $auth($unkeyed);
check('missing website key gets 403', $result === false && str_contains($out, 'INVALID API KEY'));

$_SERVER['HTTP_X_API_KEY'] = '';
[$result, $out] = $auth($unkeyed);
check('empty request key fails closed without website key',
    $result === false && str_contains($out, 'API KEY IS MISSING'));

// ---------- API key rotation: appKeys parsing, stale-key auth, greeting usha ----------
section('API key rotation');
$greet = fn(Config $cfg, string $method): array => captured(function () use ($cfg, $method) {
    $_SERVER['REQUEST_METHOD'] = $method;
    return GreetingController::processGreeting(Request::fromGlobals(), $cfg);
});

$rotating = test_config_with_keys($config, 'site-key', ' app-current , , app-stale1 ,app-stale2 ');
check('appKeys parses, trims and drops empty entries',
    $rotating->appKeys === ['app-current', 'app-stale1', 'app-stale2']);
check('stale keys are the tail of the list', $rotating->staleAppKeys() === ['app-stale1', 'app-stale2']);

$_SERVER['REQUEST_URI'] = '/';
$_SERVER['HTTP_X_API_KEY'] = 'app-current';
[$r] = $auth($rotating);
check('current app key authenticates', $r === true);
$_SERVER['HTTP_X_API_KEY'] = 'site-key';
[$r] = $auth($rotating);
check('website key authenticates', $r === true);
$_SERVER['HTTP_X_API_KEY'] = 'app-stale1';
[$r, $out] = $auth($rotating);
check('stale app key authenticates on the greeting route', $r === true && $out === '');

$_SERVER['REQUEST_URI'] = '/?x=1';
[$r] = $auth($rotating);
check('stale app key authenticates on greeting with a query string', $r === true);
$_SERVER['REQUEST_URI'] = '/download';
[$r, $out] = $auth($rotating);
check('stale app key refused on other routes', $r === false && str_contains($out, 'INVALID API KEY'));

$_SERVER['REQUEST_URI'] = '/';
$_SERVER['HTTP_X_API_KEY'] = 'app-stale3';
[$r, $out] = $auth($rotating);
check('unknown key gets 403 on the greeting route too', $r === false && str_contains($out, 'INVALID API KEY'));

// A missing or empty API_APP_KEYS revokes app keys entirely, fail closed.
$noApps = test_config_with_keys($config, 'site-key', '');
$_SERVER['HTTP_X_API_KEY'] = 'app-stale1';
[$r, $out] = $auth($noApps);
check('empty API_APP_KEYS revokes stale keys', $r === false && str_contains($out, 'INVALID API KEY'));
$_SERVER['HTTP_X_API_KEY'] = 'app-current';
[$r] = $auth($noApps);
check('empty API_APP_KEYS revokes the current app key too', $r === false);
$_SERVER['HTTP_X_API_KEY'] = 'site-key';
[$r] = $auth($noApps);
check('website key survives an empty app key list', $r === true);

// ---------- greeting usha: only stale app key holders learn the current key ----------
$fullKeys = test_config_with_keys($config, 'site-key', 'app-current,app-stale1,app-stale2');

$_SERVER['HTTP_X_API_KEY'] = 'app-stale1';
[, $out] = $greet($fullKeys, 'GET');
$json = json_decode($out, true);
check('stale key greeting carries usha = current key', ($json['usha'] ?? null) === 'app-current');
check('stale key greeting keeps the regular fields',
    ($json['message'] ?? '') === 'Welcome to Logophilia API.' && ($json['status'] ?? '') === 'success');

$_SERVER['HTTP_X_API_KEY'] = 'app-current';
[, $out] = $greet($fullKeys, 'GET');
check('current key greeting reveals nothing', !array_key_exists('usha', (array)json_decode($out, true)));
$_SERVER['HTTP_X_API_KEY'] = 'site-key';
[, $out] = $greet($fullKeys, 'GET');
check('website key greeting reveals nothing', !array_key_exists('usha', (array)json_decode($out, true)));
unset($_SERVER['HTTP_X_API_KEY']);
[, $out] = $greet($fullKeys, 'GET');
check('missing key greeting reveals nothing', !array_key_exists('usha', (array)json_decode($out, true)));
$_SERVER['HTTP_X_API_KEY'] = 'app-stale1';
[, $out] = $greet($fullKeys, 'POST');
check('non-GET greeting reveals nothing', !array_key_exists('usha', (array)json_decode($out, true)));

unset($_SERVER['HTTP_X_API_KEY'], $_SERVER['REQUEST_URI']);

// ---------- CorsMiddleware: browser checks and the native-client marker ----------
section('CorsMiddleware');
$cors = fn(): array => captured(function () use ($config) {
    try {
        (new CorsMiddleware($config))->handle(Request::fromGlobals(), testing: true);
        return true;
    } catch (Throwable) {
        return false;
    }
});

unset($_SERVER['HTTP_ORIGIN'], $_SERVER['HTTP_REFERER']);
$_SERVER['REQUEST_METHOD'] = 'GET';

// The native client identifies itself honestly; no Origin or Referer needed.
$_SERVER['HTTP_X_CLIENT'] = Config::APP_CLIENT_MARKER;
[$result, $out] = $cors();
check('marked native client passes without Origin or Referer', $result === true && $out === '');

// The marker overrides browser checks: a hostile Origin is not refused.
$_SERVER['HTTP_ORIGIN'] = 'https://evil.example';
[$result, $out] = $cors();
check('marked native client with hostile origin passes', $result === true && $out === '');
unset($_SERVER['HTTP_ORIGIN']);

// The marker is matched exactly; a near miss stays subject to the Referer check.
$_SERVER['HTTP_X_CLIENT'] = Config::APP_CLIENT_MARKER . '-x';
[$result, $out] = $cors();
check('unrecognized marker value gets 403', $result === false && str_contains($out, 'INVALID REFERRER'));

// A stray preflight from the marked client is answered with an empty body.
// CLI cannot read back the status code, so 204 is asserted as "no JSON body".
$_SERVER['HTTP_X_CLIENT'] = Config::APP_CLIENT_MARKER;
$_SERVER['REQUEST_METHOD'] = 'OPTIONS';
[$result, $out] = $cors();
check('marked client preflight exits with no body', $result === false && $out === '');

// Browser regression: without the marker, no Origin and no Referer is refused.
unset($_SERVER['HTTP_X_CLIENT']);
$_SERVER['REQUEST_METHOD'] = 'GET';
[$result, $out] = $cors();
check('unmarked request without Origin or Referer gets 403', $result === false && str_contains($out, 'INVALID REFERRER'));

// Browser regression: an allowed origin still passes the CORS check.
$_SERVER['HTTP_ORIGIN'] = 'https://logophilia.eu';
[$result, $out] = $cors();
check('allowed origin still passes', $result === true && $out === '');
unset($_SERVER['HTTP_ORIGIN']);

// ---------- summary ----------
echo "::endgroup::\n";
echo '::notice::' . esc("$pass checks passed, " . count($failures) . ' failed') . "\n";
if ($failures !== []) {
    // Exit codes are taken mod 256, so cap the count.
    exit(min(count($failures), 255));
}
exec('rm -rf ' . escapeshellarg($base));
