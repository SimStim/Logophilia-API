<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Services\NewsletterService;

final class NewsletterController extends Controller
{
    public static function processNewsletter(string $method): bool
    {
        if (!self::checkMethod(actualMethod: $method, permittedMethod: 'POST')) return false;
        $email = $_POST["email"] ?? "";
        $consent = $_POST["consent"] ?? "";
        if (!$email) {
            http_response_code(response_code: 422);
            echo json_encode([
                'message' => strtoupper(string: "A valid email address is required."),
                'status' => 'error'
            ]);
            return false;
        }
        return self::respond(NewsletterService::process(
            email: $email,
            consent: $consent,
            ip: $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0',
        ));
    }
}
