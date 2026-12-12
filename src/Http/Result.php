<?php

declare(strict_types=1);

namespace App\Http;

/**
 * HTTP response data. A null body means "no body" (e.g. 204 No Content).
 */
final readonly class Result
{
    private function __construct(
        public int $status,
        public ?array $body = null,
        public ?string $file = null,
    ) {
    }

    public static function json(array $body, int $status = 200): self
    {
        return new self(status: $status, body: $body);
    }

    public static function file(string $path, int $status = 200): self
    {
        return new self(status: $status, file: $path);
    }

    public static function empty(int $status = 204): self
    {
        return new self(status: $status);
    }
}
