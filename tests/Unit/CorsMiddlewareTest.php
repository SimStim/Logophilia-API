<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Config;
use App\Middleware\CorsMiddleware;

final class CorsMiddlewareTest extends ApiTestCase
{
    public function testMarkedNativeClientPassesWithoutOriginOrReferer(): void
    {
        [$terminated, $body] = $this->cors(server: ['HTTP_X_CLIENT' => Config::APP_CLIENT_MARKER]);

        self::assertFalse($terminated);
        self::assertSame('', $body);
        self::assertSame(200, http_response_code());
    }

    public function testMarkedNativeClientIgnoresAHostileOrigin(): void
    {
        [$terminated] = $this->cors(server: [
            'HTTP_X_CLIENT' => Config::APP_CLIENT_MARKER,
            'HTTP_ORIGIN' => 'https://evil.example',
        ]);

        self::assertFalse($terminated);
    }

    public function testAMarkerNearMissStaysSubjectToTheRefererCheck(): void
    {
        [$terminated, $body] = $this->cors(server: [
            'HTTP_X_CLIENT' => Config::APP_CLIENT_MARKER . '-x',
        ]);

        self::assertTrue($terminated);
        self::assertSame(403, http_response_code());
        self::assertSame('ACCESS FORBIDDEN FOR INVALID REFERRER.', $this->json($body)['message']);
    }

    public function testMarkedClientPreflightIsAnsweredWithNoBody(): void
    {
        [$terminated, $body] = $this->cors(
            method: 'OPTIONS',
            server: ['HTTP_X_CLIENT' => Config::APP_CLIENT_MARKER],
        );

        self::assertTrue($terminated);
        self::assertSame(204, http_response_code());
        self::assertSame('', $body);
    }

    public function testUnmarkedRequestWithoutOriginOrRefererIsRefused(): void
    {
        [$terminated, $body] = $this->cors();

        self::assertTrue($terminated);
        self::assertSame(403, http_response_code());
        self::assertSame('ACCESS FORBIDDEN FOR INVALID REFERRER.', $this->json($body)['message']);
    }

    public function testAnAllowedOriginPasses(): void
    {
        [$terminated] = $this->cors(server: ['HTTP_ORIGIN' => 'https://logophilia.eu']);

        self::assertFalse($terminated);
        self::assertSame(200, http_response_code());
    }

    public function testAnAllowedOriginWithATrailingSlashPasses(): void
    {
        [$terminated] = $this->cors(server: ['HTTP_ORIGIN' => 'https://logophilia.eu/']);

        self::assertFalse($terminated);
    }

    public function testADisallowedOriginIsRefused(): void
    {
        [$terminated, $body] = $this->cors(server: ['HTTP_ORIGIN' => 'https://evil.example']);

        self::assertTrue($terminated);
        self::assertSame(403, http_response_code());
        self::assertSame('ACCESS FORBIDDEN FOR INVALID ORIGIN.', $this->json($body)['message']);
    }

    public function testARefererFromAnAllowedHostPasses(): void
    {
        [$terminated] = $this->cors(server: ['HTTP_REFERER' => 'https://logophilia.eu/blog/post']);

        self::assertFalse($terminated);
    }

    public function testARefererFromAnotherHostIsRefused(): void
    {
        [$terminated, $body] = $this->cors(server: ['HTTP_REFERER' => 'https://evil.example/post']);

        self::assertTrue($terminated);
        self::assertSame('ACCESS FORBIDDEN FOR INVALID REFERRER.', $this->json($body)['message']);
    }

    /**
     * @param array<string, mixed> $server
     * @return array{0: bool, 1: string}
     */
    private function cors(string $method = 'GET', array $server = []): array
    {
        return $this->terminate(fn() => (new CorsMiddleware($this->config()))->handle(
            $this->request(method: $method, server: $server),
            testing: true,
        ));
    }
}
