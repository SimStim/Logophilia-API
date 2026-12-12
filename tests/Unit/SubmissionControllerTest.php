<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Controllers\SubmissionController;

final class SubmissionControllerTest extends ApiTestCase
{
    public function testNoFileIsRejected(): void
    {
        [$result, $body] = $this->submit([]);

        self::assertFalse($result);
        self::assertSame(400, http_response_code());
        self::assertSame('EXACTLY ONE FILE EXPECTED.', $this->json($body)['message']);
    }

    public function testTwoFilesAreRejected(): void
    {
        $file = ['error' => 0, 'size' => 1, 'tmp_name' => '/tmp/x', 'name' => 'a.txt'];

        [$result, $body] = $this->submit(['one' => $file, 'two' => $file]);

        self::assertFalse($result);
        self::assertSame('EXACTLY ONE FILE EXPECTED.', $this->json($body)['message']);
    }

    public function testANestedUploadIsRejectedAsMalformed(): void
    {
        // "manuscript[]" nests the upload metadata one level deeper.
        [$result, $body] = $this->submit([
            'manuscript' => [
                'error' => [0],
                'size' => [1],
                'tmp_name' => ['/tmp'],
                'name' => ['a.txt'],
            ],
        ]);

        self::assertFalse($result);
        self::assertSame(400, http_response_code());
        self::assertSame('MALFORMED FILE UPLOAD.', $this->json($body)['message']);
    }

    public function testAnotherMethodIsRejected(): void
    {
        [$result, $body] = $this->respond(fn() => SubmissionController::processSubmission(
            $this->request(method: 'GET'),
            $this->config(),
        ));

        self::assertFalse($result);
        self::assertSame(405, http_response_code());
        self::assertSame('METHOD NOT PERMITTED FOR THIS ROUTE.', $this->json($body)['message']);
    }

    /**
     * @param array<string, mixed> $files
     * @return array{0: bool, 1: string}
     */
    private function submit(array $files): array
    {
        return $this->respond(fn() => SubmissionController::processSubmission(
            $this->request(method: 'POST', files: $files),
            $this->config(),
        ));
    }
}
