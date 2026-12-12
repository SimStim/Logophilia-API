<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Config;
use App\Http\Request;
use App\Http\Responder;
use App\Services\SubmissionService;

final class SubmissionController extends Controller
{
    public static function processSubmission(Request $request, Config $config): bool
    {
        if (!self::checkMethod(actualMethod: $request->method, permittedMethod: 'POST')) return false;
        return Responder::send(SubmissionService::process(files: $request->files(), config: $config));
    }
}
