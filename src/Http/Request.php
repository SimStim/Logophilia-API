<?php

declare(strict_types=1);

namespace App\Http;

/**
 * The incoming request as data: method, route, query/post values, uploads,
 * client IP and headers. Controllers and middleware never read superglobals.
 */
final readonly class Request
{
    /**
     * @param array<string, mixed> $queryParams
     * @param array<string, mixed> $postParams
     * @param array<string, mixed> $uploadedFiles
     * @param array<string, mixed> $serverVars
     */
    public function __construct(
        public string $method,
        private string $uri,
        private array $queryParams,
        private array $postParams,
        private array $uploadedFiles,
        private array $serverVars,
        public string $ip,
    ) {
    }

    public static function fromGlobals(): self
    {
        return new self(
            method: $_SERVER['REQUEST_METHOD'] ?? 'GET',
            uri: $_SERVER['REQUEST_URI'] ?? '/',
            queryParams: $_GET,
            postParams: $_POST,
            uploadedFiles: $_FILES,
            serverVars: $_SERVER,
            ip: self::scalar(value: $_SERVER['REMOTE_ADDR'] ?? '') ?: '0.0.0.0',
        );
    }

    /** Path without the query string, e.g. "/download?fileName=x" -> "/download". */
    public function route(): string
    {
        return explode(separator: '?', string: $this->uri)[0];
    }

    public function query(string $key): string
    {
        return self::scalar(value: $this->queryParams[$key] ?? '');
    }

    public function post(string $key): string
    {
        return self::scalar(value: $this->postParams[$key] ?? '');
    }

    /** @return array<string, mixed> */
    public function files(): array
    {
        return $this->uploadedFiles;
    }

    /** A request header by its HTTP name, e.g. "X-Api-key" or "Origin". */
    public function header(string $name): string
    {
        $key = 'HTTP_' . strtoupper(string: str_replace(search: '-', replace: '_', subject: $name));
        return self::scalar(value: $this->serverVars[$key] ?? '');
    }

    /**
     * A recognized native client sent the reserved marker header. The marker is
     * matched by exact value; browsers cannot set it (it is not CORS-safelisted).
     *
     * @param list<string> $allowedClients
     */
    public function isMarkedClient(array $allowedClients): bool
    {
        return in_array(needle: $this->header('X-Client'), haystack: $allowedClients, strict: true);
    }

    /**
     * Request values are user input: an array (e.g. "email[]=x") is coerced to
     * an empty string instead of reaching a string parameter as a TypeError.
     */
    private static function scalar(mixed $value): string
    {
        return is_string($value) ? trim($value) : '';
    }
}
