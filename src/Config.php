<?php

declare(strict_types=1);

namespace App;

use RuntimeException;

/**
 * Every runtime value the application depends on: storage roots, API keys,
 * mail addresses, upload limits, CORS allow-lists and rate-limit numbers.
 * Built once in public/index.php; tests build their own instances.
 */
final readonly class Config
{
    // The reserved marker value native app clients send. Public so tests and
    // tooling reference the same constant instead of a second literal.
    public const string APP_CLIENT_MARKER = 'eu.logophilia.hermes';

    /**
     * @param list<string> $allowedOrigins
     * @param list<string> $allowedClients
     * @param list<string> $appKeys newest first
     */
    public function __construct(
        public string $downloads,
        public string $uploads,
        public string $ratelimits,
        public array $allowedOrigins,
        public array $allowedClients,
        public int $rateLimitMax,
        public int $rateLimitWindow,
        public int $maxUploadMb,
        public string $mailFrom,
        public string $contactRecipient,
        public string $newsletterRecipient,
        public string $submissionFrom,
        public string $submissionRecipient,
        public string $websiteKey,
        public array $appKeys,
    ) {
    }

    /**
     * Production configuration: paths resolved against the project root and
     * secrets read from the gitignored .env (INI format, no packages).
     *
     * @throws RuntimeException when the storage roots are missing
     */
    public static function fromEnvironment(string $root): self
    {
        $root = realpath(path: $root) ?: $root;
        $downloads = realpath(path: $root . '/downloads');
        $uploads = realpath(path: $root . '/uploads');
        // Fail closed: realpath() returns false, and appending "/" would
        // silently turn a missing root into "/".
        if ($downloads === false || !is_dir($downloads) || $uploads === false || !is_dir($uploads)) {
            throw new RuntimeException(message: 'Required storage directories are missing.');
        }
        $env = parse_ini_file(filename: $root . '/.env') ?: [];
        return new self(
            downloads: $downloads . '/',
            uploads: $uploads . '/',
            ratelimits: $root . '/ratelimits/',
            allowedOrigins: ['https://logophilia.eu', 'https://www.logophilia.eu'],
            allowedClients: [self::APP_CLIENT_MARKER],
            rateLimitMax: 4,
            rateLimitWindow: 3600,
            maxUploadMb: 10,
            mailFrom: 'noreply@logophilia.eu',
            contactRecipient: 'contact@logophilia.eu',
            newsletterRecipient: 'newsletter@logophilia.eu',
            submissionFrom: 'postmaster@logophilia.eu',
            submissionRecipient: 'idoru.toei@logophilia.eu',
            websiteKey: (string)($env['HTTP_X_API_KEY'] ?? ''),
            appKeys: self::splitKeys((string)($env['API_APP_KEYS'] ?? '')),
        );
    }

    /**
     * Comma-separated key list, trimmed, empties dropped, order preserved.
     *
     * @return list<string>
     */
    public static function splitKeys(string $raw): array
    {
        $parts = array_map(callback: trim(...), array: explode(separator: ',', string: $raw));
        return array_values(array_filter($parts, static fn(string $key): bool => $key !== ''));
    }

    /**
     * The stale tail of the app keys: every entry except the newest.
     *
     * @return list<string>
     */
    public function staleAppKeys(): array
    {
        return array_slice(array: $this->appKeys, offset: 1);
    }
}
