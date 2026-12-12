<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Controllers\GreetingController;

final class GreetingControllerTest extends ApiTestCase
{
    public function testGetReturnsTheWelcomeMessage(): void
    {
        [$result, $body] = $this->greet('GET', null);

        self::assertTrue($result);
        self::assertSame(200, http_response_code());
        self::assertSame('Welcome to Logophilia API.', $this->json($body)['message']);
        self::assertSame('success', $this->json($body)['status']);
    }

    public function testAStaleAppKeyLearnsTheCurrentKey(): void
    {
        [$result, $body] = $this->greet('GET', 'app-stale1');

        self::assertTrue($result);
        self::assertSame('app-current', $this->json($body)['usha'] ?? null);
        self::assertSame('Welcome to Logophilia API.', $this->json($body)['message']);
        self::assertSame('success', $this->json($body)['status']);
    }

    public function testTheCurrentAppKeyLearnsNothing(): void
    {
        [, $body] = $this->greet('GET', 'app-current');

        self::assertArrayNotHasKey('usha', $this->json($body));
    }

    public function testTheWebsiteKeyLearnsNothing(): void
    {
        [, $body] = $this->greet('GET', 'site-key');

        self::assertArrayNotHasKey('usha', $this->json($body));
    }

    public function testARequestWithoutAKeyLearnsNothing(): void
    {
        [, $body] = $this->greet('GET', null);

        self::assertArrayNotHasKey('usha', $this->json($body));
    }

    public function testANonGetRequestRevealsNothing(): void
    {
        // Even a stale key must not receive the rotation hint outside GET.
        [$result, $body] = $this->greet('POST', 'app-stale1');

        self::assertTrue($result);
        self::assertSame("This is Logophilia API, and you're very pushy.", $this->json($body)['message']);
        self::assertSame('partial success', $this->json($body)['status']);
        self::assertArrayNotHasKey('usha', $this->json($body));
    }

    /**
     * @return array{0: bool, 1: string}
     */
    private function greet(string $method, ?string $key): array
    {
        $server = $key === null ? [] : ['HTTP_X_API_KEY' => $key];

        return $this->respond(fn() => GreetingController::processGreeting(
            $this->request(method: $method, server: $server),
            $this->config(['app-current', 'app-stale1', 'app-stale2'], 'site-key'),
        ));
    }
}
