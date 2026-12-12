<?php

declare(strict_types=1);

namespace App\Services;

use App\Config;
use App\Http\Result;

final class SubmissionService
{
    public static function process(array $files, Config $config, ?Mailer $mailer = null): Result
    {
        $mailer ??= new Mailer();
        if (empty($files) || count($files) !== 1) {
            return Result::json([
                'message' => strtoupper(string: 'Exactly one file expected.'),
                'status' => 'error'
            ], 400);
        }
        // Get first and only file
        $file = reset(array: $files);
        // A crafted field name such as "manuscript[]" makes PHP nest the upload
        // data one level deeper, so every expected key becomes an array.
        if (
            !is_array($file)
            || !isset($file['error'], $file['size'], $file['tmp_name'], $file['name'])
            || !is_int($file['error'])
            || !is_int($file['size'])
            || !is_string($file['tmp_name'])
            || !is_string($file['name'])
        ) {
            return Result::json([
                'message' => strtoupper(string: 'Malformed file upload.'),
                'status' => 'error'
            ], 400);
        }
        if ($file['error'] !== UPLOAD_ERR_OK) {
            $errorMessage = match ($file['error']) {
                UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE => 'File too large',
                UPLOAD_ERR_PARTIAL => 'File partially uploaded',
                UPLOAD_ERR_NO_FILE => 'No file uploaded',
                default => 'Upload failed'
            };
            return Result::json([
                'message' => strtoupper(string: $errorMessage),
                'status' => 'error'
            ], 400);
        }
        if ($file['size'] === 0) {
            return Result::json([
                'message' => strtoupper(string: "Empty file not permitted."),
                'status' => 'error'
            ], 400);
        }
        if ($file['size'] > $config->maxUploadMb * 1024 * 1024) {
            return Result::json([
                'message' => strtoupper(string: "File exceeds " . $config->maxUploadMb . " MB limit."),
                'status' => 'error'
            ], 400);
        }
        // Generate hash-based filename; the original extension is appended with a
        // "-" instead of a "." so the stored name can never be an executable type.
        $fileHash = hash_file(algo: 'sha256', filename: $file['tmp_name']);
        $extension = pathinfo(path: $file['name'], flags: PATHINFO_EXTENSION);
        $filename = $fileHash . ($extension ? "-" . $extension : "");
        $destination = $config->uploads . $filename;
        // Move uploaded file
        if (!move_uploaded_file($file['tmp_name'], $destination)) {
            return Result::json([
                'message' => strtoupper(string: "Failed to save file"),
                'status' => 'error'
            ], 500);
        }
        // Send email notification for new upload
        $message = sprintf(
            "A new manuscript submission has been processed:\r\n\n"
            . "scp logophilia:" . $config->uploads . "%s .",
            $filename
        );
        $headers = [
            'From: ' . $config->submissionFrom,
            'X-Mailer: PHP/' . phpversion(),
        ];
        if (!$mailer->send(
            to: $config->submissionRecipient,
            subject: "New Manuscript Submission",
            body: $message,
            headers: $headers
        )) {
            return Result::json([
                'message' => strtoupper(string: 'Manuscript uploaded, but the notification could not be sent.'),
                'status' => 'error'
            ], 500);
        }
        return Result::json([
            'message' => 'Manuscript submission processed successfully.',
            'status' => 'success'
        ]);
    }
}
