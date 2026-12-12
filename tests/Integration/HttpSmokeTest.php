<?php

declare(strict_types=1);

namespace Tests\Integration;

use App\Config;
use Tests\Unit\ApiTestCase;

/**
 * Boots the real public/index.php behind PHP's built-in server and talks to it
 * over HTTP. This is the only test that exercises the bootstrap itself: the
 * route table, middleware order and the global exception handler.
 *
 * The app root is a throw-away directory containing a copy of index.php, a
 * symlink to vendor/ (so the real autoloader and src/ are used) and its own
 * .env and storage folders. Nothing touches the repository.
 */
final class HttpSmokeTest extends ApiTestCase
{
    private string $root;
    /** @var resource|null */
    private $server = null;
    private int $port = 0;

    protected function setUp(): void
    {
        $project = dirname(__DIR__, 2);
        $this->root = $this->tempDir('logophilia-http-');

        mkdir($this->root . 'public', 0777, true);
        copy($project . '/public/index.php', $this->root . 'public/index.php');
        // The built-in server treats a router script returning false as "serve
        // this path yourself", which would hide the app's 4xx bodies. index.php
        // is a front controller, not a router, and returns its controller's
        // boolean; this shim swallows that and always claims the request.
        file_put_contents(
            $this->root . 'public/router.php',
            "<?php\nrequire __DIR__ . '/index.php';\nreturn true;\n",
        );
        symlink($project . '/vendor', $this->root . 'vendor');
        mkdir($this->root . 'downloads', 0777, true);
        mkdir($this->root . 'uploads', 0777, true);
        mkdir($this->root . 'ratelimits', 0777, true);
        file_put_contents(
            $this->root . '.env',
            "HTTP_X_API_KEY=integration-site-key\nAPI_APP_KEYS=app-current,app-stale1\n",
        );

        $this->startServer();
    }

    protected function tearDown(): void
    {
        if ($this->server !== null) {
            proc_terminate($this->server);
            proc_close($this->server);
            $this->server = null;
        }
        parent::tearDown();
    }

    public function testGreetingRoute(): void
    {
        [$status, $body] = $this->http('/');

        self::assertSame(200, $status);
        self::assertSame('Welcome to Logophilia API.', $this->json($body)['message']);
        self::assertSame('success', $this->json($body)['status']);
    }

    public function testStaleAppKeyGetsTheCurrentKeyOverHttp(): void
    {
        [$status, $body] = $this->http('/', key: 'app-stale1');

        self::assertSame(200, $status);
        self::assertSame('app-current', $this->json($body)['usha'] ?? null);
    }

    public function testUnknownRouteIsAJson404(): void
    {
        [$status, $body] = $this->http('/nope');

        self::assertSame(404, $status);
        self::assertSame('ROUTE NOT DEFINED.', $this->json($body)['message']);
    }

    public function testWrongMethodIsA405(): void
    {
        [$status, $body] = $this->http('/contact');

        self::assertSame(405, $status);
        self::assertSame('METHOD NOT PERMITTED FOR THIS ROUTE.', $this->json($body)['message']);
    }

    public function testMissingKeyIsA401(): void
    {
        [$status, $body] = $this->http('/', key: null);

        self::assertSame(401, $status);
        self::assertSame('UNAUTHORIZED: API KEY IS MISSING.', $this->json($body)['message']);
    }

    public function testAHostileOriginIsRefusedBeforeAuth(): void
    {
        [$status, $body] = $this->http('/', headers: ['Origin: https://evil.example'], browser: true);

        self::assertSame(403, $status);
        self::assertSame('ACCESS FORBIDDEN FOR INVALID ORIGIN.', $this->json($body)['message']);
    }

    public function testAnArrayFormValueIsRejectedWithoutAFatal(): void
    {
        [$status, $body] = $this->http('/newsletter', body: 'email[]=x&consent[]=y');

        // A valid JSON body proves the request survived the input guard.
        self::assertSame(422, $status);
        self::assertSame('A VALID EMAIL ADDRESS IS REQUIRED.', $this->json($body)['message']);
    }

    public function testAnEmptyManifestIsASuccess(): void
    {
        [$status, $body] = $this->http('/freeloot');

        self::assertSame(200, $status);
        self::assertSame([], $this->json($body)['freeloot']);
    }

    public function testAMissingStorageDirectoryIsA500(): void
    {
        rename($this->root . 'downloads', $this->root . 'downloads.off');

        try {
            [$status, $body] = $this->http('/freeloot');
        } finally {
            rename($this->root . 'downloads.off', $this->root . 'downloads');
        }

        self::assertSame(500, $status);
        self::assertSame('REQUIRED STORAGE DIRECTORIES ARE MISSING.', $this->json($body)['message']);
    }

    private function startServer(): void
    {
        for ($attempt = 0; $attempt < 5; $attempt++) {
            $port = random_int(20000, 45000);
            $process = proc_open(
                [PHP_BINARY, '-S', "127.0.0.1:$port", '-t', $this->root . 'public', $this->root . 'public/router.php'],
                [['file', '/dev/null', 'r'], ['file', '/dev/null', 'a'], ['file', '/dev/null', 'a']],
                $pipes,
            );
            if (!is_resource($process)) {
                continue;
            }
            if ($this->waitForPort($port)) {
                $this->server = $process;
                $this->port = $port;
                return;
            }
            proc_terminate($process);
            proc_close($process);
        }

        self::fail('Could not start the built-in PHP server.');
    }

    private function waitForPort(int $port): bool
    {
        for ($attempt = 0; $attempt < 100; $attempt++) {
            $socket = @fsockopen('127.0.0.1', $port, $errno, $errstr, 0.1);
            if ($socket !== false) {
                fclose($socket);
                return true;
            }
            usleep(20_000);
        }
        return false;
    }

    /**
     * Defaults to a full native-client request: the marker plus the website
     * key. A browser request sends Origin/Referer and no marker. A null key
     * sends no X-Api-key header at all.
     *
     * @param list<string> $headers
     * @return array{0: int, 1: string}
     */
    private function http(
        string $path,
        ?string $key = 'integration-site-key',
        array $headers = [],
        ?string $body = null,
        bool $browser = false,
    ): array {
        if (!$browser) {
            $headers[] = 'X-Client: ' . Config::APP_CLIENT_MARKER;
            if ($key !== null) {
                $headers[] = 'X-Api-key: ' . $key;
            }
        }
        if ($body !== null) {
            $headers[] = 'Content-Type: application/x-www-form-urlencoded';
        }
        $headers[] = 'Connection: close';

        $context = stream_context_create(['http' => [
            'method' => $body === null ? 'GET' : 'POST',
            'header' => implode("\r\n", $headers),
            'content' => $body ?? '',
            'ignore_errors' => true,
            'follow_location' => 0,
            'timeout' => 5,
        ]]);
        $response = file_get_contents("http://127.0.0.1:{$this->port}{$path}", false, $context);

        $status = 0;
        foreach ($http_response_header ?? [] as $line) {
            if (preg_match('#^HTTP/\S+\s+(\d{3})#', $line, $match) === 1) {
                $status = (int) $match[1];
            }
        }

        return [$status, (string) $response];
    }
}
