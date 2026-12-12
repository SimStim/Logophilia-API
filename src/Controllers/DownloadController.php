<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Models\APIModels;

final class DownloadController extends Controller
{
    public static function processDownload(string $method): bool
    {
        if (!self::checkMethod(actualMethod: $method, permittedMethod: 'GET')) return false;
        return APIModels::sendFile(fileName: $_GET['fileName'] ?? "");
    }
}
