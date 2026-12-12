<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Http\Responder;
use App\Middleware\CorsMiddleware;
use App\Services\DownloadService;

final class DownloadController extends Controller
{
    public static function processDownload(string $method): bool
    {
        if (!self::checkMethod(actualMethod: $method, permittedMethod: 'GET')) return false;
        return Responder::send(DownloadService::sendFile(
            fileName: self::queryString('fileName'),
            isApp: CorsMiddleware::isMarkedClient(),
        ));
    }
}
