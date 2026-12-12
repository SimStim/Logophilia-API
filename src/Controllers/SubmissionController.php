<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Services\SubmissionService;

final class SubmissionController extends Controller
{
    public static function processSubmission(string $method): bool
    {
        if (!self::checkMethod(actualMethod: $method, permittedMethod: 'POST')) return false;
        return self::respond(SubmissionService::process($_FILES));
    }
}
