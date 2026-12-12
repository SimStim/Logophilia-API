<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Models\APIModels;

final class FreeLootController extends Controller
{
    public static function processFreeLoot(string $method): bool
    {
        if (!self::checkMethod(actualMethod: $method, permittedMethod: 'GET')) return false;
        return APIModels::sendFileList();
    }
}
