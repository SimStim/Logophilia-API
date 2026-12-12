<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Config;
use App\Controllers\DownloadController;

final class DownloadControllerTest extends ApiTestCase
{
    private string $base;
    private string $downloads;

    protected function setUp(): void
    {
        $this->base = $this->tempDir('logophilia-dlc-');
        $this->downloads = $this->base . 'downloads/';
        mkdir($this->downloads, 0777, true);
    }

    public function testServesAListedFile(): void
    {
        file_put_contents($this->downloads . 'loot.epub', 'A');

        [$result, $body] = $this->download('loot.epub');

        self::assertTrue($result);
        self::assertSame('A', $body);
        self::assertSame(200, http_response_code());
    }

    public function testAMarkedAppClientCountsOnTheAppChannel(): void
    {
        file_put_contents($this->downloads . 'loot.epub', 'A');

        [$result] = $this->download('loot.epub', ['HTTP_X_CLIENT' => Config::APP_CLIENT_MARKER]);

        self::assertTrue($result);
        self::assertSame('1', file_get_contents($this->downloads . 'loot.epub.app.sent'));
        self::assertFileDoesNotExist($this->downloads . 'loot.epub.web.sent');
    }

    public function testAnUnknownFileIsANotFoundResponse(): void
    {
        [$result, $body] = $this->download('missing.epub');

        self::assertFalse($result);
        self::assertSame(404, http_response_code());
        self::assertSame('FILE NOT FOUND.', $this->json($body)['message']);
    }

    public function testAnArrayFileNameIsRejectedAsNotFound(): void
    {
        // "fileName[]=x": the Request guard coerces the array to '', never a TypeError.
        [$result, $body] = $this->respond(fn() => DownloadController::processDownload(
            $this->request(query: ['fileName' => ['x']]),
            $this->config(base: $this->base),
        ));

        self::assertFalse($result);
        self::assertSame(404, http_response_code());
        self::assertSame('FILE NOT FOUND.', $this->json($body)['message']);
    }

    public function testAnotherMethodIsRejected(): void
    {
        [$result, $body] = $this->respond(fn() => DownloadController::processDownload(
            $this->request(method: 'POST', query: ['fileName' => 'loot.epub']),
            $this->config(base: $this->base),
        ));

        self::assertFalse($result);
        self::assertSame(405, http_response_code());
        self::assertSame('METHOD NOT PERMITTED FOR THIS ROUTE.', $this->json($body)['message']);
    }

    /**
     * @param array<string, mixed> $server
     * @return array{0: bool, 1: string}
     */
    private function download(string $fileName, array $server = []): array
    {
        return $this->respond(fn() => DownloadController::processDownload(
            $this->request(query: ['fileName' => $fileName], server: $server),
            $this->config(base: $this->base),
        ));
    }
}
