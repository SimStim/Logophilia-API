<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Config;
use App\Middleware\RateLimitMiddleware;

final class RateLimitMiddlewareTest extends ApiTestCase
{
    private string $base;
    private Config $config;

    protected function setUp(): void
    {
        $this->base = $this->tempDir('logophilia-rate-');
        $this->config = $this->config(base: $this->base);
        mkdir($this->config->ratelimits, 0777, true);
    }

    public function testAllowsTheConfiguredMaximumThenBlocks(): void
    {
        for ($attempt = 1; $attempt <= 4; $attempt++) {
            [$terminated] = $this->limit();

            self::assertFalse($terminated, "post #$attempt should pass");
        }

        [$terminated, $body] = $this->limit();

        self::assertTrue($terminated);
        self::assertSame(429, http_response_code());
        self::assertSame('TOO MANY REQUESTS. PLEASE TRY AGAIN LATER.', $this->json($body)['message']);
        self::assertMatchesRegularExpression('/^\d+ 4$/', (string) file_get_contents($this->counter('203.0.113.7', '/contact')));
    }

    public function testAnotherRouteIsNotLimitedForTheSameIp(): void
    {
        for ($attempt = 0; $attempt < 4; $attempt++) {
            $this->limit();
        }

        [$terminated] = $this->limit(uri: '/newsletter');

        self::assertFalse($terminated);
    }

    public function testAnotherIpIsNotLimitedForTheSameRoute(): void
    {
        for ($attempt = 0; $attempt < 4; $attempt++) {
            $this->limit();
        }

        [$terminated] = $this->limit(ip: '198.51.100.9');

        self::assertFalse($terminated);
    }

    public function testAnExpiredWindowResetsTheLimit(): void
    {
        file_put_contents($this->counter('203.0.113.7', '/contact'), (time() - 7200) . ' 4');

        [$terminated] = $this->limit();

        self::assertFalse($terminated);
        self::assertMatchesRegularExpression('/^\d+ 1$/', (string) file_get_contents($this->counter('203.0.113.7', '/contact')));
    }

    public function testGetRequestsAreNotCounted(): void
    {
        [$terminated] = $this->limit(method: 'GET', uri: '/download', ip: '198.51.100.77');

        self::assertFalse($terminated);
        self::assertFileDoesNotExist($this->counter('198.51.100.77', '/download'));
    }

    public function testAQueryStringSharesTheRouteCounter(): void
    {
        $this->limit(uri: '/contact?from=home');

        self::assertFileExists($this->counter('203.0.113.7', '/contact'));
    }

    /**
     * @return array{0: bool, 1: string}
     */
    private function limit(
        string $method = 'POST',
        string $uri = '/contact',
        string $ip = '203.0.113.7',
    ): array {
        return $this->terminate(fn() => (new RateLimitMiddleware($this->config))->handle(
            $this->request(method: $method, uri: $uri, ip: $ip),
            testing: true,
        ));
    }

    private function counter(string $ip, string $route): string
    {
        return $this->config->ratelimits . md5($ip . ':' . $route);
    }
}
