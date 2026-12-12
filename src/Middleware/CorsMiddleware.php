<?php

declare(strict_types=1);

namespace App\Middleware;

use App\Config;
use App\Http\Request;
use App\Http\Responder;
use App\Http\Result;

class CorsMiddleware
{
    public function __construct(private readonly Config $config)
    {
    }

    /**
     * Handle CORS requests
     * @param Request $request
     * @param bool $testing
     * @return void
     * @throws \Exception
     */
    public function handle(Request $request, bool $testing = false): void
    {
        // A recognized native client is not a browser: it sends no Origin, no
        // Referer and no preflight, so the browser-oriented CORS and Referer
        // checks do not apply to it. AuthMiddleware and the rate limiter still
        // apply to exempted requests.
        if ($request->isMarkedClient($this->config->allowedClients)) {
            // A stray preflight from the native client is answered here rather
            // than leaking into routing as an unknown route.
            if ($request->method === 'OPTIONS') {
                Responder::terminate(Result::empty(204), $testing);
            }
            return;
        }
        $origin = rtrim($request->header('Origin'), '/');
        $referer = $request->header('Referer');
        $isAllowedOrigin = $origin !== '' && in_array($origin, $this->config->allowedOrigins, true);
        // CORS check
        if ($isAllowedOrigin) {
            header(header: "Access-Control-Allow-Origin: $origin");
            header(header: "Access-Control-Allow-Methods: GET, POST, OPTIONS");
            header(header: "Access-Control-Allow-Headers: Content-Type, Authorization, X-Requested-With, X-Api-key");
        } elseif ($origin !== '') {
            // If Origin is present but not allowed, deny access
            Responder::terminate(Result::json([
                'status' => 'error',
                'message' => strtoupper(string: 'Access forbidden for invalid origin.')
            ], 403), $testing);
        }
        // Handle preflight requests
        if ($request->method === 'OPTIONS') {
            Responder::terminate(Result::empty(204), $testing);
        }
        // Referrer check (for direct access or from other sites)
        // If it's not a CORS request (no Origin), we check Referer
        if ($origin === '') {
            $refererHost = parse_url(url: $referer, component: PHP_URL_HOST);
            $isAllowedReferer = false;
            foreach ($this->config->allowedOrigins as $allowedOrigin) {
                if ($refererHost !== parse_url(url: $allowedOrigin, component: PHP_URL_HOST)) continue;
                $isAllowedReferer = true;
            }
            if (!$isAllowedReferer) {
                Responder::terminate(Result::json([
                    'status' => 'error',
                    'message' => strtoupper(string: 'Access forbidden for invalid referrer.')
                ], 403), $testing);
            }
        }
    }
}
