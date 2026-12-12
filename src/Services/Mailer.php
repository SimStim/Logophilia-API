<?php

declare(strict_types=1);

namespace App\Services;

final class Mailer
{
    /** @var \Closure(string, string, string, list<string>): bool */
    private readonly \Closure $transport;

    /**
     * @param null|\Closure(string, string, string, list<string>): bool $transport
     *        Test seam: replaces mail() when supplied.
     */
    public function __construct(?\Closure $transport = null)
    {
        $this->transport = $transport
            ?? static fn(string $to, string $subject, string $body, array $headers): bool
                => mail(
                    to: $to,
                    subject: $subject,
                    message: $body,
                    additional_headers: implode(separator: "\r\n", array: $headers)
                );
    }

    /**
     * @param list<string> $headers
     */
    public function send(string $to, string $subject, string $body, array $headers): bool
    {
        return ($this->transport)($to, $subject, $body, $headers);
    }
}
