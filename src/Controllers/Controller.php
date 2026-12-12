<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Http\Responder;
use App\Http\Result;

abstract class Controller
{
    protected static function queryString(string $key): string
    {
        $value = $_GET[$key] ?? '';
        return is_string($value) ? $value : '';
    }

    protected static function postString(string $key): string
    {
        $value = $_POST[$key] ?? '';
        return is_string($value) ? $value : '';
    }

    protected static function checkMethod(string $actualMethod, string $permittedMethod): bool
    {
        if ($actualMethod !== $permittedMethod) {
            return Responder::send(Result::json([
                'message' => strtoupper(string: 'Method not permitted for this route.'),
                'status' => 'error'
            ], 405));
        }
        return true;
    }
}
