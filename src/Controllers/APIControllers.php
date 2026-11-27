<?php

namespace App\Controllers;

use App\Models\APIModels;
use App\Middleware\AuthMiddleware;

final class APIControllers
{
    private static function checkMethod(string $actualMethod, string $permittedMethod): bool
    {
        if ($actualMethod !== $permittedMethod) {
            http_response_code(response_code: 405);
            echo json_encode([
                'message' => strtoupper(string: 'Method not permitted for this route.'),
                'status' => 'error'
            ]);
            return false;
        }
        return true;
    }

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
        return APIModels::processContact(email: $email, message: $message, consent: $consent);
    }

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
        return APIModels::processNewsletter(email: $email, consent: $consent);
    }

    public static function processSubmission(string $method): bool
    {
        if (!self::checkMethod(actualMethod: $method, permittedMethod: 'POST')) return false;
        return APIModels::processSubmission();
    }


    public static function processFreeLoot(string $method): bool
    {
        if (!self::checkMethod(actualMethod: $method, permittedMethod: 'GET')) return false;
        return APIModels::sendFileList();
    }

    public static function processDownload(string $method): bool
    {
        if (!self::checkMethod(actualMethod: $method, permittedMethod: 'GET')) return false;
        return APIModels::sendFile(fileName: $_GET['fileName'] ?? "");
    }
}
