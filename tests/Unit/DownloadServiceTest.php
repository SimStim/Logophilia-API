<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Services\DownloadService;
use PHPUnit\Framework\Attributes\DataProvider;

final class DownloadServiceTest extends ApiTestCase
{
    private string $dir;

    protected function setUp(): void
    {
        $this->dir = $this->tempDir('logophilia-download-');
    }

    public function testServesAListedFileAndCountsTheDownload(): void
    {
        file_put_contents($this->dir . 'loot.epub', 'A');

        $result = DownloadService::sendFile('loot.epub', false, $this->dir);

        self::assertSame(200, $result->status);
        self::assertSame($this->dir . 'loot.epub', $result->file);
        self::assertSame('1', file_get_contents($this->dir . 'loot.epub.web.sent'));
    }

    public function testMarkedAppCountsOnTheAppChannel(): void
    {
        file_put_contents($this->dir . 'loot.epub', 'A');

        DownloadService::sendFile('loot.epub', true, $this->dir);

        self::assertSame('1', file_get_contents($this->dir . 'loot.epub.app.sent'));
        self::assertFileDoesNotExist($this->dir . 'loot.epub.web.sent');
    }

    #[DataProvider('blockedNames')]
    public function testRejectsBlockedAndMissingNames(string $name): void
    {
        $result = DownloadService::sendFile($name, false, $this->dir);

        self::assertSame(404, $result->status);
        self::assertSame('FILE NOT FOUND.', $result->body['message']);
        self::assertNull($result->file);
    }

    /**
     * @return array<string, array{string}>
     */
    public static function blockedNames(): array
    {
        return [
            'empty' => [''],
            'dotfile' => ['.hidden'],
            'hash sidecar' => ['loot.epub.hash'],
            'sent sidecar' => ['loot.epub.sent'],
            'web sidecar' => ['loot.epub.web.sent'],
            'app sidecar' => ['loot.epub.app.sent'],
            'traversal' => ['../outside.txt'],
            'missing' => ['missing.epub'],
        ];
    }

    public function testAnEmptyManifestIsASuccess(): void
    {
        $result = DownloadService::listFiles($this->dir);

        self::assertSame(200, $result->status);
        self::assertSame('success', $result->body['status']);
        self::assertSame([], $result->body['freeloot']);
    }

    public function testListsOnlyLootFilesAndServesTheirHashes(): void
    {
        file_put_contents($this->dir . 'Loot One.epub', 'A');
        file_put_contents($this->dir . 'Loot Two.pdf', 'B');
        file_put_contents($this->dir . '.hidden', 'x');
        file_put_contents($this->dir . 'Loot Two.pdf.sent', '7');
        file_put_contents($this->dir . 'Loot Two.pdf.web.sent', '7');
        file_put_contents($this->dir . 'Loot Two.pdf.app.sent', '7');

        $result = DownloadService::listFiles($this->dir);

        $sha256ByName = array_column($result->body['freeloot'], 'sha256', 'name');
        self::assertSame(['Loot One.epub', 'Loot Two.pdf'], array_keys($sha256ByName));
        self::assertSame(hash('sha256', 'A'), $sha256ByName['Loot One.epub']);
        self::assertSame(hash('sha256', 'B'), $sha256ByName['Loot Two.pdf']);
        self::assertSame(hash('sha256', 'A'), file_get_contents($this->dir . 'Loot One.epub.hash'));
    }

    public function testSymlinksAreNeverListed(): void
    {
        $outside = $this->tempDir('logophilia-outside-');
        file_put_contents($outside . 'secret.txt', 'SECRET');
        symlink($outside . 'secret.txt', $this->dir . 'Evil.epub');

        $result = DownloadService::listFiles($this->dir);

        self::assertSame([], $result->body['freeloot']);
    }

    public function testAStaleHashIsRegenerated(): void
    {
        file_put_contents($this->dir . 'Loot One.epub', 'A');
        file_put_contents($this->dir . 'Loot One.epub.hash', 'stale');
        touch($this->dir . 'Loot One.epub.hash', time() - 86400);

        DownloadService::listFiles($this->dir);

        self::assertSame(hash('sha256', 'A'), file_get_contents($this->dir . 'Loot One.epub.hash'));
    }

    public function testAFreshHashIsLeftUntouched(): void
    {
        file_put_contents($this->dir . 'Loot Two.pdf', 'B');
        file_put_contents($this->dir . 'Loot Two.pdf.hash', 'fresh-correct');
        touch($this->dir . 'Loot Two.pdf', time() - 10);

        $result = DownloadService::listFiles($this->dir);

        self::assertSame('fresh-correct', file_get_contents($this->dir . 'Loot Two.pdf.hash'));
        self::assertSame('fresh-correct', $result->body['freeloot'][0]['sha256']);
    }
}
