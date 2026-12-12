<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Config;
use App\Middleware\AuthMiddleware;

final class AuthMiddlewareTest extends ApiTestCase
{
    public function testWebsiteKeyAuthenticates(): void
    {
        [$terminated, $body] = $this->auth($this->config(websiteKey: 'site-key'), 'site-key');

        self::assertFalse($terminated);
        self::assertSame('', $body);
        self::assertSame(200, http_response_code());
    }

    public function testCurrentAppKeyAuthenticatesOnEveryRoute(): void
    {
        $config = $this->config(['app-current', 'app-stale1'], 'site-key');

        [$terminated] = $this->auth($config, 'app-current', '/download');

        self::assertFalse($terminated);
    }

    public function testWrongKeyIsForbidden(): void
    {
        [$terminated, $body] = $this->auth($this->config(websiteKey: 'site-key'), 'wrong-key');

        self::assertTrue($terminated);
        self::assertSame(403, http_response_code());
        self::assertSame('FORBIDDEN: INVALID API KEY.', $this->json($body)['message']);
    }

    public function testMissingKeyIsUnauthorized(): void
    {
        [$terminated, $body] = $this->auth($this->config(websiteKey: 'site-key'), null);

        self::assertTrue($terminated);
        self::assertSame(401, http_response_code());
        self::assertSame('UNAUTHORIZED: API KEY IS MISSING.', $this->json($body)['message']);
    }

    public function testEmptyKeyIsTreatedAsMissing(): void
    {
        [$terminated, $body] = $this->auth($this->config(websiteKey: 'site-key'), '');

        self::assertTrue($terminated);
        self::assertSame(401, http_response_code());
        self::assertSame('UNAUTHORIZED: API KEY IS MISSING.', $this->json($body)['message']);
    }

    public function testAnUnconfiguredWebsiteKeyNeverMatches(): void
    {
        // A broken .env must fail closed, not accept whatever arrives.
        [$terminated, $body] = $this->auth($this->config(), 'anything');

        self::assertTrue($terminated);
        self::assertSame(403, http_response_code());
        self::assertSame('FORBIDDEN: INVALID API KEY.', $this->json($body)['message']);
    }

    public function testStaleAppKeyAuthenticatesOnTheGreetingRoute(): void
    {
        $config = $this->config(['app-current', 'app-stale1', 'app-stale2']);

        [$terminated] = $this->auth($config, 'app-stale1', '/');

        self::assertFalse($terminated);
    }

    public function testStaleAppKeyAuthenticatesWithAQueryString(): void
    {
        $config = $this->config(['app-current', 'app-stale1']);

        [$terminated] = $this->auth($config, 'app-stale1', '/?x=1');

        self::assertFalse($terminated);
    }

    public function testStaleAppKeyIsRefusedOnOtherRoutes(): void
    {
        $config = $this->config(['app-current', 'app-stale1']);

        [$terminated, $body] = $this->auth($config, 'app-stale1', '/download');

        self::assertTrue($terminated);
        self::assertSame(403, http_response_code());
        self::assertSame('FORBIDDEN: INVALID API KEY.', $this->json($body)['message']);
    }

    public function testUnknownKeyIsForbiddenOnTheGreetingRouteToo(): void
    {
        $config = $this->config(['app-current', 'app-stale1']);

        [$terminated, $body] = $this->auth($config, 'app-stale3', '/');

        self::assertTrue($terminated);
        self::assertSame(403, http_response_code());
        self::assertSame('FORBIDDEN: INVALID API KEY.', $this->json($body)['message']);
    }

    public function testAnEmptyAppKeyListRevokesEveryAppKey(): void
    {
        $config = $this->config([], 'site-key');

        [$terminated, $body] = $this->auth($config, 'app-stale1', '/');

        self::assertTrue($terminated);
        self::assertSame(403, http_response_code());
        self::assertSame('FORBIDDEN: INVALID API KEY.', $this->json($body)['message']);
    }

    public function testTheWebsiteKeySurvivesAnEmptyAppKeyList(): void
    {
        [$terminated] = $this->auth($this->config([], 'site-key'), 'site-key', '/');

        self::assertFalse($terminated);
    }

    /**
     * A null key means "no header at all".
     *
     * @return array{0: bool, 1: string}
     */
    private function auth(Config $config, ?string $key, string $uri = '/'): array
    {
        $server = $key === null ? [] : ['HTTP_X_API_KEY' => $key];

        return $this->terminate(fn() => (new AuthMiddleware($config))->handle(
            $this->request(uri: $uri, server: $server),
            testing: true,
        ));
    }
}
