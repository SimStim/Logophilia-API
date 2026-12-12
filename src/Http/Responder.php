<?php

declare(strict_types=1);

namespace App\Http;

use Exception;

/**
 * The single place that turns a Result into an actual HTTP response:
 * status code, headers, JSON body, or file stream.
 */
final class Responder
{
    public static function send(Result $result): bool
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
        if ($result->body !== null) {
            header(header: "Content-Type: application/json; charset=UTF-8");
            echo json_encode($result->body, JSON_INVALID_UTF8_SUBSTITUTE);
        }
        return $result->status < 400;
    }

    /**
     * Send a response and stop the request. Used by middleware, which must not
     * let routing continue after rejecting a request. Tests get an exception
     * instead of a process exit.
     */
    public static function terminate(Result $result, bool $testing = false): never
    {
        self::send($result);
        if ($testing) {
            throw new Exception(message: 'EXIT');
        }
        exit;
    }
}
