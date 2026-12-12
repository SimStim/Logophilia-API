<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Http\Responder;
use App\Services\DownloadService;

final class FreeLootController extends Controller
{
    public static function processFreeLoot(string $method): bool
    {
        if (!self::checkMethod(actualMethod: $method, permittedMethod: 'GET')) return false;
        return Responder::send(DownloadService::listFiles());
    }
}
