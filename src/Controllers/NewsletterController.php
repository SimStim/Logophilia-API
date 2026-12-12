<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Http\Responder;
use App\Http\Result;
use App\Services\NewsletterService;

final class NewsletterController extends Controller
{
    public static function processNewsletter(string $method): bool
    {
        if (!self::checkMethod(actualMethod: $method, permittedMethod: 'POST')) return false;
        $email = self::postString('email');
        $consent = self::postString('consent');
        if (!$email) {
            return Responder::send(Result::json([
                'message' => strtoupper(string: "A valid email address is required."),
                'status' => 'error'
            ], 422));
        }
        return Responder::send(NewsletterService::process(
            email: $email,
            consent: $consent,
            ip: $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0',
        ));
    }
}
