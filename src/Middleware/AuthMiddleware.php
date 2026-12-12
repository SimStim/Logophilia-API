<?php

declare(strict_types=1);

namespace App\Middleware;

use App\Config;
use App\Http\Request;
use App\Http\Responder;
use App\Http\Result;

class AuthMiddleware
{
    public function __construct(private readonly Config $config)
    {
    }

    /**
     * Handle the authentication request
     * @param Request $request
     * @param bool $testing
     * @return void
     * @throws \Exception
     */
    public function handle(Request $request, bool $testing = false): void
    {
        $apiKey = $request->header('X-Api-key');
        // Empty string counts as missing: it must never match an unset or empty expected key.
        if ($apiKey === '') {
            Responder::terminate(Result::json([
                'status' => 'error',
                'message' => strtoupper(string: 'Unauthorized: API Key is missing.')
            ], 401), $testing);
        }
        // Current keys are accepted on every route. A stale app key is accepted
        // only on the greeting route, where the app picks up the current key
        // ("usha") and rotates itself; the app greets before it starts working
        // by design, and when an endpoint fails it waits and restarts with a
        // greeting, so a refused stale key self-heals there.
        $staleAppKey = in_array($apiKey, $this->config->staleAppKeys(), true)
            && $request->route() === '/';
        // Strict comparison: the expected key from .env must match exactly, or fail closed.
        if (!in_array($apiKey, $this->currentKeys(), true) && !$staleAppKey) {
            Responder::terminate(Result::json([
                'status' => 'error',
                'message' => strtoupper(string: 'Forbidden: Invalid API Key.')
            ], 403), $testing);
        }
    }

    /**
     * Keys accepted on every route: the website key (changed by hand, it never
     * rotates through the API) and the current app key. Empty entries are
     * dropped, so a missing or empty .env entry stays fail-closed.
     *
     * @return list<string>
     */
    private function currentKeys(): array
    {
        $keys = [
            $this->config->websiteKey,
            $this->config->appKeys[0] ?? '',
        ];
        return array_values(array_filter($keys, static fn(string $key): bool => $key !== ''));
    }
}
