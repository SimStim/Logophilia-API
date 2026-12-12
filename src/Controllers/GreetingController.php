<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Config;
use App\Http\Request;
use App\Http\Responder;
use App\Http\Result;

final class GreetingController extends Controller
{
    public static function processGreeting(Request $request, Config $config): bool
    {
        if ($request->method === 'GET') {
            $payload = [
                'message' => 'Welcome to Logophilia API.',
                'status' => 'success'
            ];
            // Key rotation without an app release: a stale app key
            // authenticates on this route only, so its holder is told the
            // current app key under "usha" (Sanskrit: dawn) and the app
            // switches keys going forward. Holders of the current app key, of
            // the website key, or of no key at all learn nothing.
            if (in_array($request->header('X-Api-key'), $config->staleAppKeys(), true)) {
                $payload['usha'] = $config->appKeys[0];
            }
            return Responder::send(Result::json($payload));
        }
        return Responder::send(Result::json([
            "message" => "This is Logophilia API, and you're very pushy.",
            "status" => "partial success"
        ]));
    }
}
