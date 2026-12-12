<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Config;
use App\Http\Request;
use App\Http\Responder;
use App\Services\DownloadService;

final class DownloadController extends Controller
{
    public static function processDownload(Request $request, Config $config): bool
    {
        if (!self::checkMethod(actualMethod: $request->method, permittedMethod: 'GET')) return false;
        return Responder::send(DownloadService::sendFile(
            fileName: $request->query('fileName'),
            isApp: $request->isMarkedClient($config->allowedClients),
            downloads: $config->downloads,
        ));
    }
}
