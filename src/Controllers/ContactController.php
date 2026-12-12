<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Services\ContactService;

final class ContactController extends Controller
{
    public static function processContact(string $method): bool
    {
        if (!self::checkMethod(actualMethod: $method, permittedMethod: 'POST')) return false;
        $email = $_POST["email"] ?? "";
        $message = $_POST["message"] ?? "";
        $consent = $_POST["consent"] ?? "";
        $errors = [];
        if (!$email)
            $errors[] = 'A valid email address is required.';
        if (strlen($message) < 10)
            $errors[] = 'Message is required (minimum 10 characters).';
        if (!empty($errors)) {
            http_response_code(response_code: 422);
            echo json_encode([
                'message' => strtoupper(implode(separator: " / ", array: $errors)),
                'status' => 'error'
            ]);
            return false;
        }
        return self::respond(ContactService::process(
            email: $email,
            message: $message,
            consent: $consent,
            ip: $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0',
        ));
    }
}
