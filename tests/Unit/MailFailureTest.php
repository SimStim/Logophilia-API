<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Services\ContactService;
use App\Services\EmailVerifier;
use App\Services\Mailer;
use App\Services\NewsletterService;

final class MailFailureTest extends ApiTestCase
{
    public function testContactReturns500WhenMailFails(): void
    {
        $result = ContactService::process(
            email: 'reader@example.com',
            message: 'A message long enough to pass.',
            consent: 'yes',
            ip: '203.0.113.9',
            config: $this->config(),
            verifier: $this->passingVerifier(),
            mailer: $this->failingMailer(),
        );

        self::assertSame(500, $result->status);
        self::assertSame('error', $result->body['status']);
        self::assertSame(
            'FAILED TO SEND MESSAGE. PLEASE TRY AGAIN LATER.',
            $result->body['message']
        );
    }

    public function testNewsletterReturns500WhenMailFails(): void
    {
        $result = NewsletterService::process(
            email: 'reader@example.com',
            consent: 'yes',
            ip: '203.0.113.9',
            config: $this->config(),
            verifier: $this->passingVerifier(),
            mailer: $this->failingMailer(),
        );

        self::assertSame(500, $result->status);
        self::assertSame('error', $result->body['status']);
        self::assertSame(
            'FAILED TO SUBSCRIBE. PLEASE TRY AGAIN LATER.',
            $result->body['message']
        );
    }

    public function testContactSucceedsWhenMailIsAccepted(): void
    {
        $result = ContactService::process(
            email: 'reader@example.com',
            message: 'A message long enough to pass.',
            consent: 'yes',
            ip: '203.0.113.9',
            config: $this->config(),
            verifier: $this->passingVerifier(),
            mailer: $this->acceptingMailer(),
        );

        self::assertSame(200, $result->status);
        self::assertSame('success', $result->body['status']);
    }

    public function testNewsletterSucceedsWhenMailIsAccepted(): void
    {
        $result = NewsletterService::process(
            email: 'reader@example.com',
            consent: 'yes',
            ip: '203.0.113.9',
            config: $this->config(),
            verifier: $this->passingVerifier(),
            mailer: $this->acceptingMailer(),
        );

        self::assertSame(200, $result->status);
        self::assertSame('success', $result->body['status']);
    }

    public function testVerificationFailureIs422AndDoesNotSendMail(): void
    {
        $result = NewsletterService::process(
            email: 'reader@example.com',
            consent: 'yes',
            ip: '203.0.113.9',
            config: $this->config(),
            verifier: new EmailVerifier(static fn(string $email): ?string => 'The email domain could not be found.'),
            mailer: $this->failingMailer(),
        );

        self::assertSame(422, $result->status);
        self::assertSame('THE EMAIL DOMAIN COULD NOT BE FOUND.', $result->body['message']);
    }

    private function passingVerifier(): EmailVerifier
    {
        return new EmailVerifier(static fn(string $email): ?string => null);
    }

    private function failingMailer(): Mailer
    {
        return new Mailer(
            static fn(string $to, string $subject, string $body, array $headers): bool => false
        );
    }

    private function acceptingMailer(): Mailer
    {
        return new Mailer(
            static fn(string $to, string $subject, string $body, array $headers): bool => true
        );
    }
}
