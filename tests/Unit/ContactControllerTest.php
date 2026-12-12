<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Controllers\ContactController;

final class ContactControllerTest extends ApiTestCase
{
    public function testMissingEmailAndShortMessageAreReportedTogether(): void
    {
        [$result, $body] = $this->send(['email' => '', 'message' => 'too short']);

        self::assertFalse($result);
        self::assertSame(422, http_response_code());
        self::assertSame(
            'A VALID EMAIL ADDRESS IS REQUIRED. / MESSAGE IS REQUIRED (MINIMUM 10 CHARACTERS).',
            $this->json($body)['message'],
        );
    }

    public function testAShortMessageIsReportedOnItsOwn(): void
    {
        [$result, $body] = $this->send(['email' => 'reader@example.com', 'message' => 'short']);

        self::assertFalse($result);
        self::assertSame(422, http_response_code());
        self::assertSame(
            'MESSAGE IS REQUIRED (MINIMUM 10 CHARACTERS).',
            $this->json($body)['message'],
        );
    }

    public function testAWhitespaceOnlyMessageNeverReachesTheMinimum(): void
    {
        [$result, $body] = $this->send(['email' => 'reader@example.com', 'message' => '               ']);

        self::assertFalse($result);
        self::assertSame(
            'MESSAGE IS REQUIRED (MINIMUM 10 CHARACTERS).',
            $this->json($body)['message'],
        );
    }

    public function testAnotherMethodIsRejected(): void
    {
        [$result, $body] = $this->respond(fn() => ContactController::processContact(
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
    private function send(array $post): array
    {
        return $this->respond(fn() => ContactController::processContact(
            $this->request(method: 'POST', post: $post),
            $this->config(),
        ));
    }
}
