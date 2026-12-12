<?php

declare(strict_types=1);

namespace App\Services;

final class Mailer
{
    /**
     * @param list<string> $headers
     */
    public static function send(string $to, string $subject, string $body, array $headers): bool
    {
        return mail(
            to: $to,
            subject: $subject,
            message: $body,
            additional_headers: implode(separator: "\r\n", array: $headers)
        );
    }
}
