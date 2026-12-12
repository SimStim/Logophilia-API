<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Controllers\NewsletterController;

final class NewsletterControllerTest extends ApiTestCase
{
    public function testAMissingEmailIsRejected(): void
    {
        [$result, $body] = $this->subscribe([]);

        self::assertFalse($result);
        self::assertSame(422, http_response_code());
        self::assertSame('A VALID EMAIL ADDRESS IS REQUIRED.', $this->json($body)['message']);
    }

    public function testAWhitespaceOnlyEmailIsRejected(): void
    {
        // Request trims input, so spaces never count as an address.
        [$result, $body] = $this->subscribe(['email' => '   ', 'consent' => 'yes']);

        self::assertFalse($result);
        self::assertSame(422, http_response_code());
        self::assertSame('A VALID EMAIL ADDRESS IS REQUIRED.', $this->json($body)['message']);
    }

    public function testAnArrayEmailIsRejectedInsteadOfFatal(): void
    {
        [$result, $body] = $this->subscribe(['email' => ['x'], 'consent' => ['y']]);

        self::assertFalse($result);
        self::assertSame(422, http_response_code());
        self::assertSame('A VALID EMAIL ADDRESS IS REQUIRED.', $this->json($body)['message']);
    }

    public function testAnotherMethodIsRejected(): void
    {
        [$result, $body] = $this->respond(fn() => NewsletterController::processNewsletter(
            $this->request(method: 'GET'),
            $this->config(),
        ));

        self::assertFalse($result);
        self::assertSame(405, http_response_code());
        self::assertSame('METHOD NOT PERMITTED FOR THIS ROUTE.', $this->json($body)['message']);
    }

    /**
     * @param array<string, mixed> $post
     * @return array{0: bool, 1: string}
     */
    private function subscribe(array $post): array
    {
        return $this->respond(fn() => NewsletterController::processNewsletter(
            $this->request(method: 'POST', post: $post),
            $this->config(),
        ));
    }
}
