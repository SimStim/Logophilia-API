<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Http\Result;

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

    protected static function respond(Result $result): bool
    {
        http_response_code(response_code: $result->status);
        if ($result->file !== null) {
            header(header: "Content-Description: File Transfer");
            header(header: "Content-Type: application/octet-stream");
            header(header: "Content-Disposition: attachment; filename=\"" . basename($result->file) . "\"");
            header(header: "Expires: 0");
            header(header: "Cache-Control: must-revalidate");
            header(header: "Pragma: public");
            header(header: "Content-Length: " . filesize($result->file));
            readfile($result->file);
            return true;
        }
        header(header: "Content-Type: application/json; charset=UTF-8");
        echo json_encode($result->body);
        return $result->status < 400;
    }
}
