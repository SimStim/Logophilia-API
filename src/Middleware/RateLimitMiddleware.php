<?php

declare(strict_types=1);

namespace App\Middleware;

use App\Config;
use App\Http\Request;
use App\Http\Responder;
use App\Http\Result;

class RateLimitMiddleware
{
    public function __construct(private readonly Config $config)
    {
    }

    /**
     * Limit POST requests per client IP and route (fixed window, file based).
     * @param Request $request
     * @param bool $testing
     * @return void
     * @throws \Exception
     */
    public function handle(Request $request, bool $testing = false): void
    {
        if ($request->method !== 'POST') return;
        $ip = $request->ip;
        $route = $request->route();
        if (!is_dir($this->config->ratelimits))
            mkdir($this->config->ratelimits, 0755, true);
        $counterFile = $this->config->ratelimits . md5(string: $ip . ':' . $route);
        $now = time();
        // Fail open: an unwritable directory must never take the API down.
        if (($handle = fopen(filename: $counterFile, mode: 'c+')) === false) return;
        flock(stream: $handle, operation: LOCK_EX);
        $parts = sscanf(trim((string)stream_get_contents(stream: $handle)), '%d %d') ?: [];
        $windowStart = $parts[0] ?? 0;
        $count = $parts[1] ?? 0;
        if ($now - $windowStart >= $this->config->rateLimitWindow) {
            $windowStart = $now;
            $count = 0;
        }
        if ($count >= $this->config->rateLimitMax) {
            header(header: 'Retry-After: ' . ($windowStart + $this->config->rateLimitWindow - $now));
            flock(stream: $handle, operation: LOCK_UN);
            fclose($handle);
            Responder::terminate(Result::json([
                'status' => 'error',
                'message' => strtoupper(string: 'Too many requests. Please try again later.')
            ], 429), $testing);
        }
        $count++;
        ftruncate($handle, 0);
        rewind($handle);
        fwrite($handle, data: "$windowStart $count");
        fflush($handle);
        flock(stream: $handle, operation: LOCK_UN);
        fclose($handle);
    }
}
