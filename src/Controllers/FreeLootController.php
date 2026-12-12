<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Config;
use App\Http\Request;
use App\Http\Responder;
use App\Services\DownloadService;

final class FreeLootController extends Controller
{
    public static function processFreeLoot(Request $request, Config $config): bool
    {
        if (!self::checkMethod(actualMethod: $request->method, permittedMethod: 'GET')) return false;
        return Responder::send(DownloadService::listFiles(downloads: $config->downloads));
    }
}
