<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Middleware\AuthMiddleware;

final class GreetingController extends Controller
{
    public static function processGreeting(string $method): bool
    {
        header(header: "Content-Type: application/json; charset=UTF-8");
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
            echo json_encode($payload);
        } else {
            echo json_encode([
                "message" => "This is Logophilia API, and you're very pushy.",
                "status" => "partial success"
            ]);
        }
        return true;
    }
}
