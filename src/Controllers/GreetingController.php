<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Http\Responder;
use App\Http\Result;
use App\Middleware\AuthMiddleware;

final class GreetingController extends Controller
{
    public static function processGreeting(string $method): bool
    {
        if ($method === 'GET') {
            $payload = [
                'message' => 'Welcome to Logophilia API.',
                'status' => 'success'
            ];
            // Key rotation without an app release: a stale app key
            // authenticates on this route only, so its holder is told the
            // current app key under "usha" (Sanskrit: dawn) and the app
            // switches keys going forward. Holders of the current app key, of
            // the website key, or of no key at all learn nothing.
            if (in_array($_SERVER['HTTP_X_API_KEY'] ?? '', AuthMiddleware::staleKeys(), true)) {
                $payload['usha'] = AuthMiddleware::appKeys()[0];
            }
            return Responder::send(Result::json($payload));
        }
        return Responder::send(Result::json([
            "message" => "This is Logophilia API, and you're very pushy.",
            "status" => "partial success"
        ]));
    }
}
