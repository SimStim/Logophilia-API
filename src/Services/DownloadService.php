<?php

declare(strict_types=1);

namespace App\Services;

use App\Http\Result;

final class DownloadService
{
    private const string HASH_EXTENSION = '.hash';
    private const string HASH_ALGORITHM = 'sha256';
    // Download counters: filename.ext.web.sent for the website and
    // filename.ext.app.sent for the app — one shared template where only the
    // channel token differs, so both are the same length and both end in
    // ".sent", which is the tail the manifest filter and the download guard
    // already hide. Counters start from zero: pre-channel counts were mixed.
    private const string SENT_EXTENSION = '.sent';
    private const string WEB_SENT_EXTENSION = '.web' . self::SENT_EXTENSION;
    private const string APP_SENT_EXTENSION = '.app' . self::SENT_EXTENSION;

    public static function listFiles(string $downloads): Result
    {
        $filePath = $downloads;
        $files = scandir($filePath);
        $fileList = array_diff($files, ['.', '..'])
                |> (fn($x) => array_filter(
                    array: $x,
                    callback: static fn(string $fileName): bool => !str_starts_with(haystack: $fileName, needle: '.')
                        && !str_ends_with(haystack: $fileName, needle: self::HASH_EXTENSION)
                        && !str_ends_with(haystack: $fileName, needle: self::SENT_EXTENSION)
                        && !is_link(filename: $filePath . $fileName)
                ))
                |> array_values(...);
        if (empty($fileList)) {
            // An empty folder is a deliberate empty manifest, not a failure:
            // the success status lets clients distinguish it from a malformed
            // response (design outline §4, "Empty manifest").
            return Result::json([
                'message' => 'This is the end of the world as we know it: there is no free loot!',
                'freeloot' => [],
                'status' => 'success'
            ]);
        }
        $freeloot = [];
        foreach ($fileList as $fileName) {
            $file = $filePath . $fileName;
            $hashFile = $file . self::HASH_EXTENSION;
            if (is_file($hashFile) && filemtime($hashFile) < filemtime($file))
                unlink($hashFile);
            if (!is_file($hashFile)) {
                $hash = hash_file(algo: self::HASH_ALGORITHM, filename: $file);
                // Write a dot-prefixed temp file and rename it atomically, so
                // concurrent list requests never read an empty or partial hash.
                $tempFile = $downloads . '.' . $fileName . self::HASH_EXTENSION . '.tmp';
                if (file_put_contents($tempFile, $hash, flags: LOCK_EX) !== false)
                    @rename($tempFile, $hashFile);
            }
            $hash = trim(file_get_contents($hashFile));
            $freeloot[] = [
                'name' => $fileName,
                'size' => filesize($file),
                'sha256' => $hash
            ];
        }
        return Result::json([
            'message' => 'Here is your free loot!',
            'freeloot' => $freeloot,
            'status' => 'success'
        ]);
    }

    public static function sendFile(string $fileName, bool $isApp, string $downloads): Result
    {
        $fileName = basename($fileName);
        $filePath = $downloads . $fileName;
        $isAllowed = $fileName !== ''
            && !str_starts_with(haystack: $fileName, needle: '.')
            && !str_ends_with(haystack: $fileName, needle: self::HASH_EXTENSION)
            && !str_ends_with(haystack: $fileName, needle: self::SENT_EXTENSION)
            && file_exists($filePath)
            && str_starts_with(haystack: (string)realpath(path: $filePath), needle: $downloads);
        if ($isAllowed) {
            // Per-channel sent counter beside the file (mirrors the .hash
            // convention): a marked native client syncs via the app channel,
            // everything else counts as the website.
            $fileSent = $filePath
                . ($isApp ? self::APP_SENT_EXTENSION : self::WEB_SENT_EXTENSION);
            if (($handle = fopen(filename: $fileSent, mode: 'c+')) !== false) {
                flock(stream: $handle, operation: LOCK_EX);
                $count = (int)trim((string)stream_get_contents(stream: $handle));
                ftruncate($handle, 0);
                rewind($handle);
                fwrite($handle, data: (string)($count + 1));
                fflush($handle);
                flock(stream: $handle, operation: LOCK_UN);
                fclose($handle);
            }
            return Result::file(path: $filePath);
        }
        // A real 404, not a 200 with an error body: a stale page or an
        // outdated manifest must see the failure status. Missing and
        // invalid names share the same code on purpose, so probing the
        // download folder learns nothing beyond "not found".
        return Result::json([
            'message' => strtoupper(string: 'File not found.'),
            'status' => 'error'
        ], 404);
    }
}
