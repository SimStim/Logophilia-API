<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Services\SubmissionService;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Validation branches only: the success path needs a real HTTP upload (so
 * move_uploaded_file() works) and stays in tests/run.php's territory.
 */
final class SubmissionServiceTest extends ApiTestCase
{
    public function testNoFileIsRejected(): void
    {
        $result = SubmissionService::process([], $this->config());

        self::assertSame(400, $result->status);
        self::assertSame('EXACTLY ONE FILE EXPECTED.', $result->body['message']);
    }

    public function testTwoFilesAreRejected(): void
    {
        $file = self::upload();

        $result = SubmissionService::process(['one' => $file, 'two' => $file], $this->config());

        self::assertSame(400, $result->status);
        self::assertSame('EXACTLY ONE FILE EXPECTED.', $result->body['message']);
    }

    public function testANestedUploadIsMalformed(): void
    {
        $result = SubmissionService::process(
            ['manuscript' => ['error' => [0], 'size' => [1], 'tmp_name' => ['/tmp'], 'name' => ['a.txt']]],
            $this->config(),
        );

        self::assertSame(400, $result->status);
        self::assertSame('MALFORMED FILE UPLOAD.', $result->body['message']);
    }

    #[DataProvider('uploadErrors')]
    public function testUploadErrorsAreMappedToMessages(int $error, string $message): void
    {
        $result = SubmissionService::process(['manuscript' => self::upload(error: $error)], $this->config());

        self::assertSame(400, $result->status);
        self::assertSame($message, $result->body['message']);
    }

    /**
     * @return array<string, array{int, string}>
     */
    public static function uploadErrors(): array
    {
        return [
            'ini size' => [UPLOAD_ERR_INI_SIZE, 'FILE TOO LARGE'],
            'form size' => [UPLOAD_ERR_FORM_SIZE, 'FILE TOO LARGE'],
            'partial' => [UPLOAD_ERR_PARTIAL, 'FILE PARTIALLY UPLOADED'],
            'no file' => [UPLOAD_ERR_NO_FILE, 'NO FILE UPLOADED'],
            'other' => [UPLOAD_ERR_CANT_WRITE, 'UPLOAD FAILED'],
        ];
    }

    public function testAnEmptyFileIsRejected(): void
    {
        $result = SubmissionService::process(['manuscript' => self::upload(size: 0)], $this->config());

        self::assertSame(400, $result->status);
        self::assertSame('EMPTY FILE NOT PERMITTED.', $result->body['message']);
    }

    public function testAnOversizedFileIsRejected(): void
    {
        $limit = $this->config()->maxUploadMb * 1024 * 1024;

        $result = SubmissionService::process(
            ['manuscript' => self::upload(size: $limit + 1)],
            $this->config(),
        );

        self::assertSame(400, $result->status);
        self::assertSame('FILE EXCEEDS 10 MB LIMIT.', $result->body['message']);
    }

    /**
     * @return array{error: int, size: int, tmp_name: string, name: string}
     */
    private static function upload(int $error = UPLOAD_ERR_OK, int $size = 3): array
    {
        return [
            'error' => $error,
            'size' => $size,
            'tmp_name' => '/tmp/does-not-need-to-exist',
            'name' => 'manuscript.txt',
        ];
    }
}
