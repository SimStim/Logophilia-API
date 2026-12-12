<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Services\EmailVerifier;
use PHPUnit\Framework\TestCase;

final class EmailVerifierTest extends TestCase
{
    public function testCrlfInjectionIsRejectedBeforeAnyNetworkAccess(): void
    {
        // The real verifier, no seam: the CRLF guard runs before DNS/SMTP.
        $verifier = new EmailVerifier();

        self::assertSame(
            'The email address contains invalid characters.',
            $verifier->verify("x\r\nBcc: victim@evil.com")
        );
        self::assertSame(
            'The email address contains invalid characters.',
            $verifier->verify("victim@evil.com\n")
        );
    }

    public function testInjectedCheckerReplacesVerification(): void
    {
        $verifier = new EmailVerifier(
            static fn(string $email): ?string => $email === 'ok@example.com' ? null : 'rejected'
        );

        self::assertNull($verifier->verify('ok@example.com'));
        self::assertSame('rejected', $verifier->verify('bad@example.com'));
    }
}
