<?php

declare(strict_types=1);

namespace App\Middleware;

use Exception;

class CorsMiddleware
{
    private array $allowedOrigins = [
//        "http://localhost:1313",
        'https://logophilia.eu',
        'https://www.logophilia.eu'
    ];

    // Native app clients are recognized by a reserved marker header, matched
    // by exact value. It is deliberately not CORS-safelisted and never
    // advertised in Access-Control-Allow-Headers, so a web page cannot attach
    // it to a simple request, and a fetch that sets it forces a preflight
    // that still fails below: only honest native clients reach the exemption.
    private array $allowedClients = [
        'eu.logophilia.hermes',
    ];

    /**
     * Handle CORS requests
     * @param bool $testing
     * @return void
     * @throws Exception
     */
    public function handle(bool $testing = false): void
    {
        // A recognized native client is not a browser: it sends no Origin, no
        // Referer and no preflight, so the browser-oriented CORS and Referer
        // checks do not apply to it. AuthMiddleware and the rate limiter still
        // apply to exempted requests.
        if (in_array(trim($_SERVER['HTTP_X_CLIENT'] ?? ''), $this->allowedClients, true)) {
            // A stray preflight from the native client is answered here rather
            // than leaking into routing as an unknown route.
            if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
                http_response_code(response_code: 204);
                if ($testing) throw new Exception(message: 'EXIT');
                exit;
            }
            return;
        }
        $origin = rtrim($_SERVER['HTTP_ORIGIN'] ?? '', '/');
        $referer = $_SERVER['HTTP_REFERER'] ?? '';
        $isAllowedOrigin = $origin && in_array($origin, $this->allowedOrigins);
        // CORS check
        if ($isAllowedOrigin) {
            header(header: "Access-Control-Allow-Origin: $origin");
            header(header: "Access-Control-Allow-Methods: GET, POST, OPTIONS");
            header(header: "Access-Control-Allow-Headers: Content-Type, Authorization, X-Requested-With, X-Api-key");
        } elseif ($origin) {
            // If Origin is present but not allowed, deny access
            http_response_code(response_code: 403);
            echo json_encode([
                'status' => 'error',
                'message' => strtoupper(string: 'Access forbidden for invalid origin.')
            ]);
            if ($testing) throw new Exception(message: 'EXIT');
            exit;
        }
        // Handle preflight requests
        if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
            http_response_code(response_code: 204);
            if ($testing) throw new Exception(message: 'EXIT');
            exit;
        }
        // Referrer check (for direct access or from other sites)
        // If it's not a CORS request (no Origin), we check Referer
        if (!$origin) {
            $refererHost = parse_url(url: $referer, component: PHP_URL_HOST);
            $isAllowedReferer = false;
            foreach ($this->allowedOrigins as $allowedOrigin) {
                if ($refererHost !== parse_url(url: $allowedOrigin, component: PHP_URL_HOST)) continue;
                $isAllowedReferer = true;
            }
            if (!$isAllowedReferer) {
                http_response_code(response_code: 403);
                echo json_encode([
                    'status' => 'error',
                    'message' => strtoupper(string: 'Access forbidden for invalid referrer.')
                ]);
                if ($testing) throw new Exception(message: 'EXIT');
                exit;
            }
        }
    }
}
