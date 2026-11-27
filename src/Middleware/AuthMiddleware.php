<?php

declare(strict_types=1);

namespace App\Middleware;

use Exception;

class AuthMiddleware
{
    private array $validKeys {
        get => $this->validKeys = self::currentKeys();
    }

    // The app access keys from .env, comma-separated and newest first: the
    // first entry is the current key, the rest are stale keys. Shared with the
    // greeting endpoint, which hands a stale holder the current key under
    // "usha" (Sanskrit: dawn) so the app can rotate without a release.
    public static function appKeys(): array
    {
        $parts = array_map(callback: trim(...), array: explode(separator: ',', string: $_ENV["API_APP_KEYS"] ?? ''));
        return array_values(array_filter($parts, static fn(string $key): bool => $key !== ''));
    }

    // The stale tail of appKeys(): every entry except the newest.
    public static function staleKeys(): array
    {
        return array_slice(array: self::appKeys(), offset: 1);
    }

    // Keys accepted on every route: the website key (changed by hand, it never
    // rotates through the API) and the current app key. Empty entries are
    // dropped, so a missing or empty .env entry stays fail-closed.
    private static function currentKeys(): array
    {
        $keys = [
            (string)($_ENV["HTTP_X_API_KEY"] ?? ''),
            self::appKeys()[0] ?? '',
        ];
        return array_values(array_filter($keys, static fn(string $key): bool => $key !== ''));
    }

    /**
     * Handle the authentication request
     * @param bool $testing
     * @return void
     * @throws Exception
     */
    public function handle(bool $testing = false): void
    {
        $apiKey = $_SERVER['HTTP_X_API_KEY'] ?? null;
        // Empty string counts as missing: it must never match an unset or empty expected key.
        if ($apiKey === null || $apiKey === '') {
            http_response_code(response_code: 401);
            echo json_encode([
                'status' => 'error',
                'message' => strtoupper(string: 'Unauthorized: API Key is missing.')
            ]);
            if ($testing) throw new Exception(message: 'EXIT');
            exit;
        }
        // Current keys are accepted on every route. A stale app key is accepted
        // only on the greeting route, where the app picks up the current key
        // ("usha") and rotates itself; the app greets before it starts working
        // by design, and when an endpoint fails it waits and restarts with a
        // greeting, so a refused stale key self-heals there. The route is
        // derived exactly as in public/index.php.
        $route = explode(separator: '?', string: $_SERVER['REQUEST_URI'] ?? '')[0];
        $staleAppKey = in_array($apiKey, self::staleKeys(), true) && $route === '/';
        // Strict comparison: the expected key from .env must match exactly, or fail closed.
        if (!in_array($apiKey, $this->validKeys, true) && !$staleAppKey) {
            http_response_code(response_code: 403);
            echo json_encode([
                'status' => 'error',
                'message' => strtoupper(string: 'Forbidden: Invalid API Key.')
            ]);
            if ($testing) throw new Exception(message: 'EXIT');
            exit;
        }
    }
}
