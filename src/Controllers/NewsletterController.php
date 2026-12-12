<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Config;
use App\Http\Request;
use App\Http\Responder;
use App\Http\Result;
use App\Services\NewsletterService;

final class NewsletterController extends Controller
{
    public static function processNewsletter(Request $request, Config $config): bool
    {
        if (!self::checkMethod(actualMethod: $request->method, permittedMethod: 'POST')) return false;
        $email = $request->post('email');
        $consent = $request->post('consent');
        if (!$email) {
            return Responder::send(Result::json([
                'message' => strtoupper(string: "A valid email address is required."),
                'status' => 'error'
            ], 422));
        }
        return Responder::send(NewsletterService::process(
            email: $email,
            consent: $consent,
            ip: $request->ip,
            config: $config,
        ));
    }
}
