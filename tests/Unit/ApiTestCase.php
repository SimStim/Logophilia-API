<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Config;
use App\Http\Request;
use PHPUnit\Framework\TestCase;

/**
 * Shared helpers for unit tests. Nothing here touches the repository or sends
 * mail: directories are temporary, mail and DNS/SMTP are replaced through the
 * service seams.
 */
abstract class ApiTestCase extends TestCase
{
    /** @var list<string> */
    private array $temporaryDirectories = [];

    protected function tearDown(): void
    {
        foreach ($this->temporaryDirectories as $directory) {
            if (is_dir($directory)) {
                $this->removeTree($directory);
            }
        }
        $this->temporaryDirectories = [];
    }

    /**
     * @param list<string> $appKeys
     */
    protected function config(array $appKeys = [], string $websiteKey = '', ?string $base = null): Config
    {
        $base ??= sys_get_temp_dir() . '/logophilia-unit/';
        return new Config(
            downloads: $base . 'downloads/',
            uploads: $base . 'uploads/',
            ratelimits: $base . 'ratelimits/',
            allowedOrigins: ['https://logophilia.eu', 'https://www.logophilia.eu'],
            allowedClients: [Config::APP_CLIENT_MARKER],
            rateLimitMax: 4,
            rateLimitWindow: 3600,
            maxUploadMb: 10,
            mailFrom: 'noreply@test.invalid',
            contactRecipient: 'contact@test.invalid',
            newsletterRecipient: 'newsletter@test.invalid',
            submissionFrom: 'postmaster@test.invalid',
            submissionRecipient: 'submission@test.invalid',
            websiteKey: $websiteKey,
            appKeys: $appKeys,
        );
    }

    /**
     * @param array<string, mixed> $query
     * @param array<string, mixed> $post
     * @param array<string, mixed> $server
     * @param array<string, mixed> $files
     */
    protected function request(
        string $method = 'GET',
        string $uri = '/',
        array $query = [],
        array $post = [],
        array $server = [],
        array $files = [],
        string $ip = '203.0.113.9',
    ): Request {
        return new Request(
            method: $method,
            uri: $uri,
            queryParams: $query,
            postParams: $post,
            uploadedFiles: $files,
            serverVars: $server,
            ip: $ip,
        );
    }

    /**
     * Runs a controller call and returns [return value, emitted body].
     *
     * The CLI SAPI has no real response lifecycle: status codes are asserted
     * through http_response_code(), which still works, and headers are simply
     * discarded. Once PHPUnit has written its own output, header() warns about
     * "headers already sent"; that warning is swallowed here because it is an
     * artefact of the test harness, while every other warning fails the test.
     *
     * @return array{0: mixed, 1: string}
     */
    protected function respond(callable $fn): array
    {
        // No request lifecycle in CLI: normalise so a pass-through leaves 200.
        http_response_code(200);
        set_error_handler(static function (int $severity, string $message): bool {
            if (str_contains($message, 'Cannot modify header information')) {
                return true;
            }
            throw new \ErrorException($message, 0, $severity);
        });
        ob_start();
        try {
            $value = $fn();
        } finally {
            $body = (string) ob_get_clean();
            restore_error_handler();
        }
        return [$value, $body];
    }

    /**
     * Runs a middleware call and reports whether it terminated the request.
     * The testing seam turns terminate() into an "EXIT" exception; anything
     * else is a real failure and is rethrown.
     *
     * @return array{0: bool, 1: string} [terminated, emitted body]
     */
    protected function terminate(callable $fn): array
    {
        return $this->respond(function () use ($fn): bool {
            try {
                $fn();
                return false;
            } catch (\Exception $exception) {
                if ($exception->getMessage() !== 'EXIT') {
                    throw $exception;
                }
                return true;
            }
        });
    }

    /**
     * @return array<string, mixed>
     */
    protected function json(string $body): array
    {
        return (array) json_decode($body, true, flags: JSON_THROW_ON_ERROR);
    }

    /** A throw-away directory, removed after the test. */
    protected function tempDir(string $prefix = 'logophilia-unit-'): string
    {
        $directory = sys_get_temp_dir() . '/' . $prefix . bin2hex(random_bytes(6)) . '/';
        mkdir($directory, 0777, true);
        $this->temporaryDirectories[] = $directory;
        return $directory;
    }

    private function removeTree(string $directory): void
    {
        $directory = rtrim($directory, '/') . '/';
        foreach (scandir($directory) ?: [] as $entry) {
            if ($entry === '.' || $entry === '..') continue;
            $path = $directory . $entry;
            if (is_dir($path) && !is_link($path)) {
                $this->removeTree($path);
            } else {
                unlink($path);
            }
        }
        rmdir($directory);
    }
}
