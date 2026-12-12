<?php

declare(strict_types=1);

namespace App\Http;

/**
 * A controller response in data form: the model decides status and payload,
 * the controller is the only place that emits it with header()/echo/readfile().
 */
final readonly class Result
{
    private function __construct(
        public int $status,
        public array $body = [],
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
}
