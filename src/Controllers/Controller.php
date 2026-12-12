<?php

declare(strict_types=1);

namespace App\Controllers;

abstract class Controller
{
    protected static function checkMethod(string $actualMethod, string $permittedMethod): bool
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
}
