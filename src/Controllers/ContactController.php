<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Config;
use App\Http\Request;
use App\Http\Responder;
use App\Http\Result;
use App\Services\ContactService;

final class ContactController extends Controller
{
    public static function processContact(Request $request, Config $config): bool
    {
        if (!self::checkMethod(actualMethod: $request->method, permittedMethod: 'POST')) return false;
        $email = $request->post('email');
        $message = $request->post('message');
        $consent = $request->post('consent');
        $errors = [];
        if (!$email)
            $errors[] = 'A valid email address is required.';
        if (strlen($message) < 10)
            $errors[] = 'Message is required (minimum 10 characters).';
        if (!empty($errors)) {
            return Responder::send(Result::json([
                'message' => strtoupper(implode(separator: " / ", array: $errors)),
                'status' => 'error'
            ], 422));
        }
        return Responder::send(ContactService::process(
            email: $email,
            message: $message,
            consent: $consent,
            ip: $request->ip,
            config: $config,
        ));
    }
}
