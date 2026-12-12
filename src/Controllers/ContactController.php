<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Http\Responder;
use App\Http\Result;
use App\Services\ContactService;

final class ContactController extends Controller
{
    public static function processContact(string $method): bool
    {
        if (!self::checkMethod(actualMethod: $method, permittedMethod: 'POST')) return false;
        $email = self::postString('email');
        $message = self::postString('message');
        $consent = self::postString('consent');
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
            ip: $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0',
        ));
    }
}
